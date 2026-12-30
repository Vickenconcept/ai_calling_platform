<?php

namespace App\Calling\Insights;

use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CallInsight;
use App\Models\CallIssue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Everything the Command Center shows, counted from the stored calls and findings of the current
 * workspace. No AI here: a number on screen is always one the database can account for.
 */
class InsightReport
{
    private const DAYS = 28;

    private const NOT_ANSWERED = ['no_answer', 'voicemail', 'failed'];

    /** Fewer calls than this say nothing about an hour of the day. */
    private const MIN_CALLS_PER_HOUR = 5;

    /** @return array<string, mixed> */
    public function build(int $teamId, bool $withTests): array
    {
        $week = now()->subDays(7);
        $previous = now()->subDays(14);
        $from = now()->subDays(self::DAYS - 1)->startOfDay();

        $calls = Call::query()->where('status', '!=', 'cancelled')->where('created_at', '>=', $from)
            ->when(! $withTests, fn (Builder $q) => $q->where('is_test', false))
            ->get(['id', 'outcome', 'direction', 'mood', 'urgent', 'analysed_at', 'created_at', 'to_number', 'contact_id', 'summary', 'handled_at']);
        $insights = CallInsight::query()->where('occurred_at', '>=', $from)
            ->when(! $withTests, fn (Builder $q) => $q->whereHas('call', fn (Builder $call) => $call->where('is_test', false)))
            ->orderByDesc('occurred_at')->orderByDesc('id')->get();

        $issues = $this->issues($insights);

        return [
            'week' => $this->period($calls->where('created_at', '>=', $week), $insights->where('occurred_at', '>=', $week)),
            'before' => $this->period(
                $calls->where('created_at', '>=', $previous)->where('created_at', '<', $week),
                $insights->where('occurred_at', '>=', $previous)->where('occurred_at', '<', $week),
            ),
            'chart' => $this->chart($calls, $insights),
            'mood' => collect(['happy', 'neutral', 'unhappy'])->mapWithKeys(fn (string $m) => [$m => $calls->where('mood', $m)->count()])->all(),
            'urgent' => $calls->where('urgent', true)->whereNull('handled_at')->where('created_at', '>=', $week)->sortByDesc('created_at')->take(5)
                ->map(fn (Call $c) => [
                    'id' => $c->id,
                    'who' => (string) $c->to_number,
                    'why' => $insights->firstWhere('call_id', $c->id)?->detail ?? $c->summary,
                    'at' => $c->created_at?->toIso8601String(),
                ])->values()->all(),
            'issues' => $issues,
            'attention' => array_values(array_slice(array_filter($issues, fn (array $i) => $i['needs_attention']), 0, 3)),
            'praise' => $insights->where('kind', 'praise')->take(4)
                ->map(fn (CallInsight $i) => ['topic' => $i->topic, 'quote' => $i->quote, 'call_id' => $i->call_id])->values()->all(),
            'hours' => $this->bestHours($teamId, $calls),
        ];
    }

    /**
     * @param  Collection<int, Call>  $calls
     * @param  Collection<int, CallInsight>  $insights
     * @return array<string, int>
     */
    private function period(Collection $calls, Collection $insights): array
    {
        $finished = $calls->whereNotNull('outcome');

        return [
            'calls' => $calls->count(),
            'answered' => $finished->whereNotIn('outcome', self::NOT_ANSWERED)->count(),
            'unhappy' => $calls->where('mood', 'unhappy')->count(),
            'complaints' => $insights->where('kind', 'complaint')->count(),
            'appointments' => $finished->where('outcome', 'appointment_booked')->count(),
        ];
    }

    /**
     * @param  Collection<int, Call>  $calls
     * @param  Collection<int, CallInsight>  $insights
     * @return array{days: list<string>, calls: list<int>, complaints: list<int>}
     */
    private function chart(Collection $calls, Collection $insights): array
    {
        $perDay = fn (Collection $rows, string $column) => $rows->countBy(fn ($row) => $row->{$column}->toDateString());
        $callDays = $perDay($calls, 'created_at');
        $complaintDays = $perDay($insights->where('kind', 'complaint'), 'occurred_at');

        $chart = ['days' => [], 'calls' => [], 'complaints' => []];
        for ($back = self::DAYS - 1; $back >= 0; $back--) {
            $date = now()->subDays($back);
            $chart['days'][] = $date->format('M j');
            $chart['calls'][] = (int) ($callDays[$date->toDateString()] ?? 0);
            $chart['complaints'][] = (int) ($complaintDays[$date->toDateString()] ?? 0);
        }

        return $chart;
    }

    /**
     * Points that come up again and again, the most pressing first.
     *
     * @param  Collection<int, CallInsight>  $insights  Newest first.
     * @return list<array<string, mixed>>
     */
    private function issues(Collection $insights): array
    {
        $marks = CallIssue::query()->get()->keyBy(fn (CallIssue $i) => "{$i->kind}|{$i->topic}");
        $groups = $insights->where('kind', '!=', 'praise')->groupBy(fn (CallInsight $i) => "{$i->kind}|{$i->topic}");
        // A point marked fixed stays on the list while it is quiet, so the owner can see that it worked.
        foreach ($marks->where('status', 'fixed') as $key => $mark) {
            if (! $groups->has($key)) {
                $groups->put($key, collect());
            }
        }

        return $groups->map(function (Collection $rows, string $key) use ($marks) {
            [$kind, $topic] = explode('|', $key, 2);
            $mark = $marks->get($key);
            $status = $mark->status ?? 'open';
            $weeks = array_map(
                fn (int $back) => $rows->filter(fn (CallInsight $i) => $i->occurred_at > now()->subDays(7 * ($back + 1)) && $i->occurred_at <= now()->subDays(7 * $back))->count(),
                [3, 2, 1, 0],
            );
            [$before, $now] = [$weeks[2], $weeks[3]];
            $since = $mark?->marked_at ? $rows->where('occurred_at', '>', $mark->marked_at)->count() : null;
            $high = $rows->where('severity', 'high')->where('occurred_at', '>', now()->subDays(7))->isNotEmpty();

            return [
                'kind' => $kind,
                'topic' => $topic,
                'status' => $status,
                'week' => $now,
                'before' => $before,
                'total' => $rows->count(),
                'weeks' => $weeks,
                'since_marked' => $since,
                'needs_attention' => ($status === 'open' && ($high || $now >= 3 || ($now >= 2 && $now > $before)))
                    || ($status === 'fixed' && $since > 0),
                'advice' => $mark->advice ?? null,
                'advice_is_old' => $mark?->advice !== null && $rows->count() > $mark->advised_count,
                'examples' => $rows->take(3)->map(fn (CallInsight $i) => ['call_id' => $i->call_id, 'detail' => $i->detail, 'quote' => $i->quote])->values()->all(),
            ];
        })->sortByDesc(fn (array $i) => [$i['needs_attention'], $i['week'], $i['total']])->values()->all();
    }

    /**
     * The hours, in the workspace's own country, when outgoing calls were picked up most.
     *
     * @param  Collection<int, Call>  $calls
     * @return list<array{hour: int, calls: int, rate: int}>
     */
    private function bestHours(int $teamId, Collection $calls): array
    {
        $country = CallingSetting::forTeam($teamId)->country;
        $zone = (string) config("countries.{$country}.tz", config('app.timezone'));

        return $calls->where('direction', '!=', 'inbound')->whereNotNull('outcome')
            ->groupBy(fn (Call $c) => (int) $c->created_at->setTimezone($zone)->format('G'))
            ->filter(fn (Collection $rows) => $rows->count() >= self::MIN_CALLS_PER_HOUR)
            ->map(fn (Collection $rows, int $hour) => [
                'hour' => $hour,
                'calls' => $rows->count(),
                'rate' => (int) round($rows->whereNotIn('outcome', self::NOT_ANSWERED)->count() / $rows->count() * 100),
            ])
            ->sortByDesc('rate')->take(3)->values()->all();
    }
}
