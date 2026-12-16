<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A signed-in device. Only the hash is stored, so a leaked database holds no usable token. */
class ApiToken extends Model
{
    public const LIFETIME_DAYS = 90;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The plain value is returned once and never stored. */
    public static function issue(User $user, string $device): string
    {
        $plain = Str::random(64);
        static::create([
            'user_id' => $user->id,
            'name' => $device,
            'token' => hash('sha256', $plain),
            'expires_at' => now()->addDays(self::LIFETIME_DAYS),
        ]);

        return $plain;
    }

    public static function findValid(?string $plain): ?self
    {
        return $plain
            ? static::query()->where('token', hash('sha256', $plain))->where('expires_at', '>', now())->first()
            : null;
    }
}
