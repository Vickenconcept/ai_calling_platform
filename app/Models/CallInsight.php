<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\CallInsightFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing a caller raised: a complaint, praise, a request or a question nobody could answer. */
class CallInsight extends Model
{
    /** @use HasFactory<CallInsightFactory> */
    use BelongsToTenant, HasFactory;

    public const KINDS = ['complaint', 'praise', 'request', 'unanswered'];

    public const SEVERITIES = ['low', 'medium', 'high'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Call::class);
    }
}
