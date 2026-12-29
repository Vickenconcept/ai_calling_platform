<?php

namespace App\Calling\Billing;

use App\Models\Team;
use App\Models\UsageEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The free trial a new account gets: calls cost it nothing until the date passes or, when the admin
 * set a limit, the free minutes are used. Both numbers come from the admin's settings.
 */
class Trial
{
    /** The usage entry a free minute is recorded under. */
    public const USAGE = 'trial_minutes';

    /** One trial per person: a deleted account made again, or the same mailbox written another way, gets no second one. */
    public function start(Team $team, ?string $email = null): void
    {
        $days = (int) config('calling.trial.days');
        $first = $email === null || DB::table('trial_claims')->insertOrIgnore(['email_hash' => self::fingerprint($email), 'created_at' => now()]) > 0;
        if ($days > 0 && $first) {
            $team->forceFill(['trial_ends_at' => now()->addDays($days)])->save();
        }
    }

    /** The same for every way of writing one mailbox: name+anything@, and dots in a Gmail address. */
    public static function fingerprint(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', strtolower(trim($email)), 2), 2, '');
        $name = explode('+', $name)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$name, $domain] = [str_replace('.', '', $name), 'gmail.com'];
        }

        return hash('sha256', $name.'@'.$domain);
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
