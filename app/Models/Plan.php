<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A monthly plan the admin offers: its price, the call credit that comes with it and what it allows. */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer', 'credit_cents' => 'integer', 'price_cents_per_minute' => 'integer', 'rollover' => 'boolean',
            'max_agents' => 'integer', 'max_concurrent' => 'integer', 'daily_call_limit' => 'integer',
            'own_number' => 'boolean', 'features' => 'array', 'highlighted' => 'boolean', 'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
