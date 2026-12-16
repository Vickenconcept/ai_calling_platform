<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class NumberOrder extends Model
{
    use BelongsToTenant;

    public const AWAITING_DOCUMENTS = 'awaiting_documents';

    public const IN_REVIEW = 'in_review';

    public const ACTION_NEEDED = 'action_needed';

    public const DECLINED = 'declined';

    public const EXPIRED = 'expired';

    public const READY = 'ready';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** Orders the carrier may still turn into a number. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [self::AWAITING_DOCUMENTS, self::IN_REVIEW, self::ACTION_NEEDED]);
    }
}
