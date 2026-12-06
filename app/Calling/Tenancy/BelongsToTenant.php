<?php

namespace App\Calling\Tenancy;

use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Scopes a model to the current tenant. With a tenant set, queries are filtered
 * and new rows get its team_id; creating a row for another tenant is refused.
 * With no tenant set (scheduler, webhooks) nothing is filtered, so code on those
 * paths must always filter by team_id explicitly or go through a model it found
 * by a tenant-unique key.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $id = app(TenantContext::class)->id();
            if ($id !== null) {
                $query->where($query->getModel()->getTable().'.team_id', $id);
            }
        });

        static::creating(function ($model) {
            $id = app(TenantContext::class)->id();
            if ($model->team_id === null && $id !== null) {
                $model->team_id = $id;
            }
            if ($model->team_id === null) {
                throw new LogicException(static::class.' needs a team_id (no tenant context is set).');
            }
            if ($id !== null && (int) $model->team_id !== $id) {
                throw new LogicException('Cannot create '.static::class.' for another tenant.');
            }
        });
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
