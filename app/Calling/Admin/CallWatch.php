<?php

namespace App\Calling\Admin;

use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the platform admin sees across every workspace: the calls, the figures, and the things
 * that look wrong. Read only. Pausing a workspace is the one action, and it lives in the controller.
 */
class CallWatch
{
    /** @return Builder<Call> */
    public function calls(?int $teamId = null, ?string $outcome = null, ?string $words = null, int $days = 7, bool $answeredOnly = false): Builder
    {
        $words = trim((string) $words);

        return Call::withoutGlobalScopes()
            ->where('created_at', '>=', now()->subDays(max(1, min($days, 365))))
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when($answeredOnly, fn (Builder $q) => $q->where('duration_seconds', '>=', 5)->whereRaw("coalesce(outcome, '') not in ('no_answer', 'failed', 'voicemail')"))
            ->when($outcome === 'none', fn (Builder $q) => $q->whereNull('outcome'))
            ->when($outcome && $outcome !== 'none', fn (Builder $q) => $q->where('outcome', $outcome))
            ->when($words !== '', function (Builder $q) use ($words) {
                $like = '%'.addcslashes($words, '%_\\').'%';
                $q->where(fn (Builder $any) => $any->where('to_number', 'like', $like)->orWhere('from_number', 'like', $like)
                    ->orWhere('summary', 'like', $like)->orWhere('transcript', 'like', $like));
            });
    }

    /** @return array<string, int> */
    public function figures(?int $teamId = null, int $days = 7): array
    {
        $row = $this->calls($teamId, null, null, $days)->toBase()->selectRaw(
            "count(*) as calls,
            coalesce(sum(duration_seconds), 0) as seconds,
            sum(case when outcome = 'no_answer' then 1 else 0 end) as no_answer,
            sum(case when outcome = 'failed' or status = 'failed' then 1 else 0 end) as failed,
            sum(case when outcome = 'opted_out' then 1 else 0 end) as opted_out,
            sum(case when is_test = 1 then 1 else 0 end) as tests,
            sum(case when duration_seconds >= 5 and coalesce(outcome, '') not in ('no_answer', 'failed') then 1 else 0 end) as answered"
        )->first();

        return [
            'calls' => (int) $row->calls, 'minutes' => (int) ceil($row->seconds / 60), 'answered' => (int) $row->answered,
            'no_answer' => (int) $row->no_answer, 'failed' => (int) $row->failed, 'opted_out' => (int) $row->opted_out, 'tests' => (int) $row->tests,
        ];
    }

    /** @return array<string, int> how many calls ended each way */
    public function outcomes(?int $teamId = null, int $days = 7): array
    {
        return $this->calls($teamId, null, null, $days)->toBase()->selectRaw("coalesce(outcome, 'not_yet_known') as result, count(*) as total")
            ->groupBy('result')->orderByDesc('total')->pluck('total', 'result')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The busiest workspaces.
     *
     * @return list<array{id: int, name: string, calls: int, minutes: int, paused: bool}>
     */
    public function busiest(int $days = 7, int $limit = 8): array
    {
        $rows = $this->calls(null, null, null, $days)->toBase()->select('team_id', DB::raw('count(*) as calls'), DB::raw('coalesce(sum(duration_seconds), 0) as seconds'))
            ->groupBy('team_id')->orderByDesc('calls')->limit($limit)->get();
        $names = Team::withTrashed()->whereKey($rows->pluck('team_id'))->pluck('name', 'id');
        $paused = CallingSetting::withoutGlobalScopes()->whereIn('team_id', $rows->pluck('team_id'))->where('kill_switch', true)->pluck('team_id')->all();

        return $rows->map(fn ($r) => [
            'id' => (int) $r->team_id, 'name' => $names[$r->team_id] ?? 'Deleted workspace', 'calls' => (int) $r->calls,
            'minutes' => (int) ceil($r->seconds / 60), 'paused' => in_array($r->team_id, $paused, true),
        ])->all();
    }

    /**
     * Things that look wrong, most worrying first. Each says which workspace and how to see the calls.
     *
     * @return list<array{kind: string, team_id: int, workspace: string, title: string, detail: string, count: int, filter: array<string, mixed>}>
     */
    public function flags(?int $teamId = null): array
    {
        $found = [...$this->spikes($teamId), ...$this->repeatDialing($teamId), ...$this->calledAfterOptOut($teamId), ...$this->failing($teamId)];
        $names = Team::withTrashed()->whereKey(array_unique(array_column($found, 'team_id')))->pluck('name', 'id');

        return array_map(fn (array $f) => $f + ['workspace' => $names[$f['team_id']] ?? 'Deleted workspace'], $found);
    }

    /** @return list<array<string, mixed>> */
    private function spikes(?int $teamId): array
    {
        $now = now();
        $today = $this->base($teamId)->where('created_at', '>=', $now->copy()->subDay())->groupBy('team_id')->pluck(DB::raw('count(*)'), 'team_id');
        $before = $this->base($teamId)->where('created_at', '>=', $now->copy()->subDays(8))->where('created_at', '<', $now->copy()->subDay())
            ->groupBy('team_id')->pluck(DB::raw('count(*)'), 'team_id');

        $flags = [];
        foreach ($today as $team => $count) {
            $usual = ($before[$team] ?? 0) / 7;
            if ($count >= 20 && $count > 3 * $usual) {
                $flags[] = [
                    'kind' => 'spike', 'team_id' => (int) $team, 'count' => (int) $count,
                    'title' => 'Far more calls than usual',
                    'detail' => "{$count} calls in the last day, against about ".round($usual).' a day before.',
                    'filter' => ['workspace' => (int) $team, 'days' => 1],
                ];
            }
        }

        return $flags;
    }

    /** @return list<array<string, mixed>> */
    private function repeatDialing(?int $teamId): array
    {
        $rows = $this->base($teamId)->where('created_at', '>=', now()->subDay())->whereNotNull('to_number')
            ->groupBy('team_id', 'to_number')->havingRaw('count(*) >= 5')
            ->select('team_id', 'to_number', DB::raw('count(*) as n'))->orderByDesc('n')->limit(20)->get();

        return $rows->map(fn ($r) => [
            'kind' => 'repeat', 'team_id' => (int) $r->team_id, 'count' => (int) $r->n,
            'title' => 'The same number called again and again',
            'detail' => "{$r->to_number} was called {$r->n} times in the last day.",
            'filter' => ['workspace' => (int) $r->team_id, 'days' => 1, 'q' => $r->to_number],
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function calledAfterOptOut(?int $teamId): array
    {
        $rows = $this->base($teamId)->where('calls.created_at', '>=', now()->subDays(7))->whereNotNull('calls.contact_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('calls as earlier')
                ->whereColumn('earlier.contact_id', 'calls.contact_id')->whereColumn('earlier.id', '<', 'calls.id')->where('earlier.outcome', 'opted_out'))
            ->groupBy('calls.team_id')->select('calls.team_id', DB::raw('count(*) as n'))->get();

        return $rows->map(fn ($r) => [
            'kind' => 'opted_out', 'team_id' => (int) $r->team_id, 'count' => (int) $r->n,
            'title' => 'Called again after asking to stop',
            'detail' => "{$r->n} calls this week went to people who had already asked not to be called.",
            'filter' => ['workspace' => (int) $r->team_id, 'days' => 7],
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function failing(?int $teamId): array
    {
        $rows = $this->base($teamId)->where('created_at', '>=', now()->subDay())->groupBy('team_id')
            ->havingRaw('count(*) >= 10')->havingRaw("sum(case when outcome = 'failed' or status = 'failed' then 1 else 0 end) * 2 >= count(*)")
            ->select('team_id', DB::raw('count(*) as n'))->get();

        return $rows->map(fn ($r) => [
            'kind' => 'failing', 'team_id' => (int) $r->team_id, 'count' => (int) $r->n,
            'title' => 'Half or more of the calls are failing',
            'detail' => "Most of the last {$r->n} calls in a day did not connect.",
            'filter' => ['workspace' => (int) $r->team_id, 'days' => 1, 'outcome' => 'failed'],
        ])->all();
    }

    /** Test calls are the owner's own phone, so they never count towards a flag. */
    private function base(?int $teamId): Builder
    {
        return Call::withoutGlobalScopes()->where('calls.is_test', false)->when($teamId, fn (Builder $q) => $q->where('calls.team_id', $teamId));
    }
}
