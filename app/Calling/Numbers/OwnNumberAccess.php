<?php

namespace App\Calling\Numbers;

use App\Models\Team;
use App\Models\User;

/** Getting a private number is switched on per workspace by the platform admin. */
class OwnNumberAccess
{
    public static function allowed(Team $team, User $user): bool
    {
        return $team->own_numbers_enabled || config('calling.numbers.own_for_all') || $user->isPlatformAdmin();
    }

    public static function request(Team $team): void
    {
        if (! $team->own_numbers_enabled && ! $team->own_numbers_requested_at) {
            $team->forceFill(['own_numbers_requested_at' => now()])->save();
        }
    }
}
