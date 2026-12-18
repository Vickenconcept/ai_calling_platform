<?php

namespace App\Calling\Billing;

use App\Models\Team;
use App\Models\UsageEntry;
use Carbon\CarbonInterface;

/**
 * The free trial a new account gets: calls cost it nothing until the date passes or, when the admin
 * set a limit, the free minutes are used. Both numbers come from the admin's settings.
 */
class Trial
{
    /** The usage entry a free minute is recorded under. */
    public const USAGE = 'trial_minutes';

    public function start(Team $team): void
    {
        $days = (int) config('calling.trial.days');
        if ($days > 0) {
            $team->forceFill(['trial_ends_at' => now()->addDays($days)])->save();
        }
    }

    /** Adds days to what is left, or starts again from today when it already ran out. */
    public function extend(Team $team, int $days): void
    {
        $from = $team->trial_ends_at?->isFuture() ? $team->trial_ends_at : now();
        $team->forceFill(['trial_ends_at' => $from->copy()->addDays($days)])->save();
    }

    /**
     * Moves every trial still running by the change in the default length, so days the admin
     * gave one account on top are kept. Finished trials are not brought back.
     */
    public function shiftRunning(int $days): void
    {
        if ($days === 0) {
            return;
        }

        Team::query()->where('trial_ends_at', '>', now())
            ->chunkById(200, fn ($teams) => $teams->each(
                fn (Team $team) => $team->forceFill(['trial_ends_at' => $team->trial_ends_at->addDays($days)])->save(),
            ));
    }

    public function end(Team $team): void
    {
        $team->forceFill(['trial_ends_at' => now()])->save();
    }

    public function covers(int $teamId, ?CarbonInterface $at = null): bool
    {
        $status = $this->status($teamId, $at);

        return $status !== null && $status['active'];
    }

    /** @return array{active: bool, ends_at: string, days_left: int, minutes_used: int, minutes_limit: int}|null null when it never had one */
    public function status(int $teamId, ?CarbonInterface $at = null): ?array
    {
        $ends = Team::query()->find($teamId)?->trial_ends_at;
        if (! $ends) {
            return null;
        }

        $at ??= now();
        $limit = (int) config('calling.trial.minutes');
        $used = (int) UsageEntry::withoutGlobalScopes()->where('team_id', $teamId)->where('type', self::USAGE)->sum('quantity');

        return [
            'active' => $ends->greaterThan($at) && ($limit === 0 || $used < $limit),
            'ends_at' => $ends->toIso8601String(),
            'days_left' => (int) max(0, ceil($at->diffInSeconds($ends, false) / 86400)),
            'minutes_used' => $used,
            'minutes_limit' => $limit,
        ];
    }
}
