<?php

namespace App\Models;

use Database\Factories\SystemFailureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One kind of failure, counted. Seen by the platform's administrator only. */
class SystemFailure extends Model
{
    /** @use HasFactory<SystemFailureFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return HasMany<SystemFailureHit, $this> */
    public function hits(): HasMany
    {
        return $this->hasMany(SystemFailureHit::class);
    }

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
