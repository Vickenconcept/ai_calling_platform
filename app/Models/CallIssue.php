<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\CallIssueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The owner's side of a recurring point: whether it was dealt with, and the advice asked for. */
class CallIssue extends Model
{
    /** @use HasFactory<CallIssueFactory> */
    use BelongsToTenant, HasFactory;

    public const STATUSES = ['open', 'noted', 'fixed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['marked_at' => 'datetime', 'advice' => 'array'];
    }
}
