<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Not tenant-scoped: the dispatcher runs across tenants and sets the context per message. */
class OutboxMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'delivered_to' => 'array', 'available_at' => 'datetime', 'dispatched_at' => 'datetime'];
    }
}
