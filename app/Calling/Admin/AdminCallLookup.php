<?php

namespace App\Calling\Admin;

use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;

/**
 * What the admin's assistant may look up, read only. When the admin picked one workspace it can
 * see that workspace and no other. It remembers which calls it showed, so an answer cites only those.
 */
class AdminCallLookup
{
    /** @var array<int, true> */
    private array $seen = [];

    /** @var array<int, bool> */
    private array $open = [];

    public function __construct(private readonly CallWatch $watch, private readonly ?int $teamId) {}

    /** @return array<string, mixed> */
    public function figures(int $days): array
    {
        $days = max(1, min($days, 90));

        return [
            'period_days' => $days,
            'workspace' => $this->teamId ? Team::withTrashed()->whereKey($this->teamId)->value('name') : 'all workspaces',
            'totals' => $this->watch->figures($this->teamId, $days),
            'calls_by_result' => $this->watch->outcomes($this->teamId, $days),
            'busiest_workspaces' => $this->teamId ? [] : $this->watch->busiest($days),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function flags(): array
    {
        return array_map(fn (array $f) => [
            'workspace' => $f['workspace'], 'problem' => $f['title'], 'detail' => $f['detail'],
        ], $this->watch->flags($this->teamId));
    }

    /** @return array{calls_found: int, calls: list<array<string, mixed>>} */
    public function search(?string $words, ?string $outcome, int $days, bool $answeredOnly = false): array
    {
        $found = $this->watch->calls($this->teamId, $outcome, $words, $days, $answeredOnly);
        $names = [];

        return ['calls_found' => (clone $found)->count(), 'calls' => $found->latest('id')->limit(15)->get()
            ->map(function (Call $call) use (&$names) {
                $this->seen[$call->id] = true;
                $names[$call->team_id] ??= Team::withTrashed()->whereKey($call->team_id)->value('name');

                return [
                    'call' => $call->id, 'workspace' => $names[$call->team_id], 'date' => $call->created_at?->toDateTimeString(),
                    'direction' => $call->direction, 'to' => $call->to_number, 'outcome' => $call->outcome,
                    'seconds' => $call->duration_seconds, 'answered' => $this->answered($call), 'test' => $call->is_test, 'summary' => $this->readable($call->team_id) ? $call->summary : null,
                ];
            })->all()];
    }

    /** @return array<string, mixed> */
    public function read(int $callId): array
    {
        $call = $this->watch->calls($this->teamId, null, null, 365)->whereKey($callId)->first();
        if (! $call) {
            return ['error' => 'There is no such call.'];
        }
        $this->seen[$call->id] = true;

        return [
            'call' => $call->id, 'workspace' => Team::withTrashed()->whereKey($call->team_id)->value('name'),
            'date' => $call->created_at?->toDateTimeString(), 'direction' => $call->direction, 'from' => $call->from_number, 'to' => $call->to_number,
            'outcome' => $call->outcome, 'seconds' => $call->duration_seconds, 'answered' => $this->answered($call), 'test' => $call->is_test,
            'how_it_ended' => $call->disconnection_reason ?? null,
            'summary' => $this->readable($call->team_id) ? $call->summary : null,
            'transcript' => $this->readable($call->team_id) ? mb_substr((string) $call->transcript, 0, 6000) : 'Hidden: this workspace switched the AI assistant off.',
        ];
    }

    private function answered(Call $call): bool
    {
        return (int) $call->duration_seconds >= 5 && ! in_array($call->outcome, ['no_answer', 'failed', 'voicemail'], true);
    }

    /** A workspace that switched the assistant off keeps what was said away from the AI service, for the admin too. */
    private function readable(int $teamId): bool
    {
        return $this->open[$teamId] ??= CallingSetting::forTeam($teamId)->analysis_enabled !== false;
    }

    /** @return list<int> */
    public function seen(): array
    {
        return array_keys($this->seen);
    }

    public function saw(int $callId): bool
    {
        return isset($this->seen[$callId]);
    }
}
