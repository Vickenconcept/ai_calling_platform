<?php

namespace App\Calling\Support;

use App\Models\User;
use Throwable;

/** Customers never learn which services run underneath; the platform admin sees the real reason. */
class CustomerMessage
{
    public const UNAVAILABLE = 'This is not available right now. Please try again, or contact support.';

    public static function for(?User $user, Throwable $e): string
    {
        return $user?->isPlatformAdmin() ? $e->getMessage() : self::UNAVAILABLE;
    }
}
