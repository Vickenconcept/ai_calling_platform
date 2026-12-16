<?php

namespace App\Calling\Numbers;

use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;

/** Getting a private number is switched on per workspace by the platform admin. */
class OwnNumberAccess
{
    public static function allowed(Team $team, User $user): bool
    {
        return $team->own_numbers_enabled || config('calling.numbers.own_for_all') || $user->isPlatformAdmin();
    }

    /** Whether the workspace has anything to do with numbers of its own. Everyone else never has to see one. */
    public static function relevant(Team $team, User $user): bool
    {
        return self::allowed($team, $user) || PhoneNumber::withoutGlobalScopes()->where('team_id', $team->id)->exists();
    }

    /** @param array<string, string|null> $details */
    public static function request(Team $team, array $details = []): void
    {
        if (! $team->own_numbers_enabled && ! $team->own_numbers_requested_at) {
            $team->forceFill(['own_numbers_requested_at' => now(), 'own_number_request' => $details ?: null])->save();
        }
    }
}
