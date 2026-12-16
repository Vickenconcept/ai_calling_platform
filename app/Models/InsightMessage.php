<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\InsightMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One line of a person's conversation with the assistant about their calls. */
class InsightMessage extends Model
{
    /** @use HasFactory<InsightMessageFactory> */
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['citations' => 'array', 'cleared_at' => 'datetime'];
    }
}
