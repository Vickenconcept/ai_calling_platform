<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Either a signed-in device (no workspace, 90 days) or an API key (one workspace, no expiry, optionally read-only).
 * Only the hash is stored, so a leaked database holds no usable token.
 */
class ApiToken extends Model
{
    public const LIFETIME_DAYS = 90;

    public const KEY_PREFIX = 'acp_';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime', 'read_only' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isKey(): bool
    {
        return $this->team_id !== null;
    }

    /** @param  Builder<ApiToken>  $query */
    public function scopeKeys(Builder $query): void
    {
        $query->whereNotNull('team_id');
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

    /** An API key for one workspace. It acts as the person who made it, and stops working if they leave. */
    public static function issueKey(User $user, Team $team, string $name, bool $readOnly): string
    {
        $plain = self::KEY_PREFIX.Str::random(40);
        static::create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => $name,
            'read_only' => $readOnly,
            'token' => hash('sha256', $plain),
            'hint' => substr($plain, -4),
        ]);

        return $plain;
    }

    public static function findValid(?string $plain): ?self
    {
        return $plain
            ? static::query()->where('token', hash('sha256', $plain))
                ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->first()
            : null;
    }
}
