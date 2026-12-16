<?php

namespace App\Calling\Insights;

use App\Models\Call;
use App\Models\CallInsight;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the assistant may look up, for one workspace and read only. It remembers which calls it
 * showed, so an answer can cite those and nothing else. No phone numbers or names are handed out.
 */
class CallLookup
{
    /** @var array<int, true> */
    private array $seen = [];

    public function __construct(private readonly int $teamId, private readonly bool $withTests) {}

    /** @return array<string, mixed> */
    public function figures(): array
    {
        $report = app(InsightReport::class)->build($this->teamId, $this->withTests);

        return [
            'last_7_days' => $report['week'],
            'the_7_days_before' => $report['before'],
            'mood_last_4_weeks' => $report['mood'],
            'best_hours_to_call' => $report['hours'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function issues(): array
    {
        $issues = array_slice(app(InsightReport::class)->build($this->teamId, $this->withTests)['issues'], 0, 20);

        return array_map(function (array $issue) {
            foreach ($issue['examples'] as $example) {
                $this->seen[(int) $example['call_id']] = true;
            }

            // The names say which period each count covers, so one is not passed off as another.
            return [
                'kind' => $issue['kind'],
                'topic' => $issue['topic'],
                'status' => $issue['status'],
                'times_in_last_7_days' => $issue['week'],
                'times_in_the_7_days_before' => $issue['before'],
                'times_in_last_4_weeks' => $issue['total'],
                'times_since_marked' => $issue['since_marked'],
                'example_calls' => $issue['examples'],
                // Handed over ready made, so citing is a matter of copying it.
                'cite_as' => implode('', array_map(fn (array $e) => "[call {$e['call_id']}]", $issue['examples'])),
            ];
        }, $issues);
    }

    /** @return array{calls_found: int, calls: list<array<string, mixed>>} */
    public function search(?string $words, ?string $kind, int $days): array
    {
        $words = trim((string) $words);
        $like = '%'.addcslashes($words, '%_\\').'%';

        $found = $this->calls()->where('created_at', '>=', now()->subDays(max(1, min($days, 365))))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where('transcript', 'like', $like)
                ->orWhereHas('insights', fn (Builder $i) => $i->where('topic', 'like', $like)->orWhere('detail', 'like', $like))))
            ->when(in_array($kind, CallInsight::KINDS, true), fn (Builder $q) => $q->whereHas('insights', fn (Builder $i) => $i->where('kind', $kind)));

        // Counted by the database: the list below is only a sample, and the assistant must not count it.
        return ['calls_found' => (clone $found)->count(), 'calls' => $found->with('insights')->latest('id')->limit(15)->get()
            ->map(function (Call $call) {
                $this->seen[$call->id] = true;

                return [
                    'call' => $call->id,
                    'date' => $call->created_at?->toDateString(),
                    'mood' => $call->mood,
                    'points' => $call->insights->map->only(['kind', 'topic', 'quote'])->all(),
                ];
            })->all()];
    }

    /** @return array<string, mixed> */
    public function read(int $callId): array
    {
        $call = $this->calls()->whereKey($callId)->first();
        if (! $call) {
            return ['error' => 'There is no such call.'];
        }
        $this->seen[$call->id] = true;

        return [
            'call' => $call->id,
            'date' => $call->created_at?->toDateTimeString(),
            'direction' => $call->direction,
            'outcome' => $call->outcome,
            'summary' => $call->summary,
            'transcript' => mb_substr((string) $call->transcript, 0, 6000),
        ];
    }

    /** @return list<int> the calls shown to the assistant, in the order it first saw them */
    public function seen(): array
    {
        return array_keys($this->seen);
    }

    public function saw(int $callId): bool
    {
        return isset($this->seen[$callId]);
    }

    /** @return Builder<Call> */
    private function calls(): Builder
    {
        return Call::query()->where('team_id', $this->teamId)->when(! $this->withTests, fn (Builder $q) => $q->where('is_test', false));
    }
}
