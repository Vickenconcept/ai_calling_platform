<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One phone someone is signed in on. */
class MobileSession extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(fn (MobileSession $session) => ApiToken::query()->where('mobile_session_id', $session->id)->delete());
    }

    protected function casts(): array
    {
        return ['remembered' => 'boolean', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refreshTokens(): HasMany
    {
        return $this->hasMany(MobileRefreshToken::class);
    }
}
