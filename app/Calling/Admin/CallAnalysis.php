<?php

namespace App\Calling\Admin;

use App\Calling\Support\PhoneRegions;
use App\Models\Call;
use App\Models\SystemFailure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The platform's calls as trends: how many, how many were answered, where they went and through which
 * service. Read only, for the admin Analysis page. A call counts as answered when someone spoke for at
 * least five seconds and it did not end as unanswered or failed, the same rule as the Calls page.
 */
class CallAnalysis
{
    private const ANSWERED = "duration_seconds >= 5 and coalesce(outcome, '') not in ('no_answer', 'failed', 'voicemail')";

    /** Distinct numbers read when grouping by country, so a very busy platform cannot make the page slow. */
    private const COUNTRY_SAMPLE = 5000;

    /** @return Builder<Call> */
    private function calls(?int $teamId, int $days, bool $withTests): Builder
    {
        return Call::withoutGlobalScopes()
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when(! $withTests, fn (Builder $q) => $q->where('is_test', false));
    }

    /**
     * @return array{
     *     tiles: array{calls: int, answered: int, answer_rate: int, minutes: int, average_seconds: int, cost_cents: int, open_failures: int},
     *     daily: array{days: list<string>, calls: list<int>, answered: list<int>},
     *     results: array<string, int>,
     *     countries: list<array{country: string, calls: int, answered: int, answer_rate: int}>,
     *     services: list<array{voice: string, carrier: string, calls: int, answer_rate: int, minutes: int, cost_cents: int}>
     * }
     */
    public function report(?int $teamId = null, int $days = 30, bool $withTests = false): array
    {
        $days = max(1, min($days, 90));
        $answered = self::ANSWERED;

        $row = $this->calls($teamId, $days, $withTests)->toBase()->selectRaw(
            "count(*) as calls, sum(case when {$answered} then 1 else 0 end) as answered, coalesce(sum(duration_seconds), 0) as seconds,
            coalesce(sum(case when {$answered} then duration_seconds else 0 end), 0) as talk_seconds, coalesce(sum(provider_cost_cents), 0) as cost"
        )->first();

        $calls = (int) $row->calls;
        $answeredCalls = (int) $row->answered;

        return [
            'tiles' => [
                'calls' => $calls,
                'answered' => $answeredCalls,
                'answer_rate' => $this->rate($answeredCalls, $calls),
                'minutes' => (int) ceil($row->seconds / 60),
                'average_seconds' => $answeredCalls ? (int) round($row->talk_seconds / $answeredCalls) : 0,
                'cost_cents' => (int) $row->cost,
                'open_failures' => SystemFailure::query()->whereNull('resolved_at')->count(),
            ],
            'daily' => $this->daily($teamId, $days, $withTests),
            'results' => $this->calls($teamId, $days, $withTests)->toBase()
                ->selectRaw("coalesce(outcome, 'not_yet_known') as result, count(*) as total")
                ->groupBy('result')->orderByDesc('total')->pluck('total', 'result')->map(fn ($n) => (int) $n)->all(),
            'countries' => $this->countries($teamId, $days, $withTests),
            'services' => $this->services($teamId, $days, $withTests),
        ];
    }

    /** @return array{days: list<string>, calls: list<int>, answered: list<int>} one point per day, empty days included */
    private function daily(?int $teamId, int $days, bool $withTests): array
    {
        $answered = self::ANSWERED;
        $rows = $this->calls($teamId, $days, $withTests)->toBase()
            ->selectRaw("date(created_at) as day, count(*) as calls, sum(case when {$answered} then 1 else 0 end) as answered")
            ->groupBy('day')->get()->keyBy('day');

        $labels = $callCounts = $answeredCounts = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i);
            $found = $rows[$day->toDateString()] ?? null;
            $labels[] = $day->format('M j');
            $callCounts[] = (int) ($found->calls ?? 0);
            $answeredCounts[] = (int) ($found->answered ?? 0);
        }

        return ['days' => $labels, 'calls' => $callCounts, 'answered' => $answeredCounts];
    }

    /** @return list<array{country: string, calls: int, answered: int, answer_rate: int}> where the people called are */
    private function countries(?int $teamId, int $days, bool $withTests): array
    {
        $answered = self::ANSWERED;
        $totals = [];

        $this->calls($teamId, $days, $withTests)->toBase()->whereNotNull('to_number')
            ->selectRaw("to_number, count(*) as calls, sum(case when {$answered} then 1 else 0 end) as answered")
            ->groupBy('to_number')->orderByDesc('calls')->limit(self::COUNTRY_SAMPLE)->get()
            ->each(function ($r) use (&$totals) {
                $country = PhoneRegions::country((string) $r->to_number) ?? '??';
                $totals[$country]['calls'] = ($totals[$country]['calls'] ?? 0) + (int) $r->calls;
                $totals[$country]['answered'] = ($totals[$country]['answered'] ?? 0) + (int) $r->answered;
            });

        $names = collect(config('countries'))->map(fn (array $c) => $c['name']);

        return collect($totals)->map(fn (array $t, string $code) => [
            'country' => $names[$code] ?? 'Other', 'calls' => $t['calls'], 'answered' => $t['answered'], 'answer_rate' => $this->rate($t['answered'], $t['calls']),
        ])->sortByDesc('calls')->take(8)->values()->all();
    }

    /** @return list<array{voice: string, carrier: string, calls: int, answer_rate: int, minutes: int, cost_cents: int}> */
    private function services(?int $teamId, int $days, bool $withTests): array
    {
        $answered = self::ANSWERED;

        return $this->calls($teamId, $days, $withTests)->toBase()
            ->selectRaw("coalesce(voice_provider, 'none') as voice, coalesce(telephony_provider, 'none') as carrier, count(*) as calls,
                sum(case when {$answered} then 1 else 0 end) as answered, coalesce(sum(duration_seconds), 0) as seconds, coalesce(sum(provider_cost_cents), 0) as cost")
            ->groupBy('voice', 'carrier')->orderByDesc('calls')->limit(10)->get()
            ->map(fn ($r) => [
                'voice' => (string) $r->voice, 'carrier' => (string) $r->carrier, 'calls' => (int) $r->calls,
                'answer_rate' => $this->rate((int) $r->answered, (int) $r->calls), 'minutes' => (int) ceil($r->seconds / 60), 'cost_cents' => (int) $r->cost,
            ])->all();
    }

    private function rate(int $part, int $whole): int
    {
        return $whole ? (int) round($part / $whole * 100) : 0;
    }
}
