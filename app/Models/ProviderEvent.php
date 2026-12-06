<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Webhook inbox row. Not tenant-scoped: it is written before the tenant is known. */
class ProviderEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
