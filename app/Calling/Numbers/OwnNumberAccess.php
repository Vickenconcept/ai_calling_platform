<?php

namespace App\Calling\Numbers;

use App\Calling\Billing\Plans;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;

/** Getting a private number comes with some plans, or is switched on per workspace by the platform admin. */
class OwnNumberAccess
{
    public static function allowed(Team $team, User $user): bool
    {
        return $team->own_numbers_enabled || config('calling.numbers.own_for_all') || $user->isPlatformAdmin()
            || (bool) app(Plans::class)->current($team->id)?->plan->own_number;
    }

    /** Whether the workspace has anything to do with numbers of its own. Everyone else never has to see one. */
    public static function relevant(Team $team, User $user): bool
    {
        return self::allowed($team, $user) || PhoneNumber::withoutGlobalScopes()->where('team_id', $team->id)->exists();
    }

    /**
     * A workspace that may have numbers of its own asks the team to set one up, for a country where numbers
     * cannot be bought online. It shows up for the admin like any other request.
     *
     * @param  array<string, string|null>  $details
     */
    public static function requestSetup(Team $team, array $details): void
    {
        $team->forceFill(['own_numbers_requested_at' => now(), 'own_number_request' => $details])->save();
    }

    /** @param array<string, string|null> $details */
    public static function request(Team $team, array $details = []): void
    {
        if (! $team->own_numbers_enabled && ! $team->own_numbers_requested_at) {
            $team->forceFill(['own_numbers_requested_at' => now(), 'own_number_request' => $details ?: null])->save();
        }
    }
}
