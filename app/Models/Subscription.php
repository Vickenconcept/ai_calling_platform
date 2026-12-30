<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The plan a workspace is on. One row for each workspace, moved on every month and when the plan changes. */
class Subscription extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected $hidden = ['card'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer', 'credit_cents' => 'integer', 'card' => 'encrypted:array',
            'current_period_start' => 'datetime', 'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime', 'reminded_at' => 'datetime', 'past_due_since' => 'datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    /**
     * Still giving what the plan offers. A late payment has a few days' grace.
     *
     * @param  Builder<Subscription>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereIn('status', ['active', 'past_due']);
    }

    public function isCurrent(): bool
    {
        return in_array($this->status, ['active', 'past_due'], true);
    }

    public function monthIsOver(): bool
    {
        return $this->current_period_end->lessThanOrEqualTo(now());
    }
}
