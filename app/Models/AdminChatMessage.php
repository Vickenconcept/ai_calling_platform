<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the platform admin's conversation with the assistant about calls. */
class AdminChatMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['citations' => 'array', 'cleared_at' => 'datetime'];
    }
}
