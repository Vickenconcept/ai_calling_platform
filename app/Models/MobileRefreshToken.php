<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Swapped once for new tokens. */
class MobileRefreshToken extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(MobileSession::class, 'mobile_session_id');
    }
}
