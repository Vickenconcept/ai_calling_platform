<?php

namespace App\Models;

use App\Calling\Calls\CallTimeline;
use App\Calling\Enums\CallStatus;
use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Call extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(fn (Call $call) => CallTimeline::created($call));
        static::updated(fn (Call $call) => CallTimeline::updated($call));
    }

    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'urgent' => 'boolean', 'analysed_at' => 'datetime', 'analysis' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'handled_at' => 'datetime', 'turn_times' => 'array', 'waveform' => 'array'];
    }

    public function insights(): HasMany
    {
        return $this->hasMany(CallInsight::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function campaignContact(): BelongsTo
    {
        return $this->belongsTo(CampaignContact::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Who a test call pretends to be ringing. */
    public function practiceContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'practice_contact_id');
    }

    /** The call from us that this one answers. */
    public function callbackOf(): BelongsTo
    {
        return $this->belongsTo(Call::class, 'callback_of_call_id');
    }

    /** Who on the team dealt with it. */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', CallStatus::active());
    }

    /** Asked for a person and nobody has dealt with it yet. After a month it is no longer waiting, only history. */
    public function scopeWaitingForPerson($query)
    {
        return $query->where('is_test', false)->whereNotIn('status', CallStatus::active())->whereNull('handled_at')
            ->where('created_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->where('urgent', true)->orWhere('outcome', 'callback_requested'));
    }

    public function needsPerson(): bool
    {
        return $this->urgent || $this->outcome === 'callback_requested';
    }

    /** Test calls do not count against campaign limits. */
    public function scopeCountsAsCall($query)
    {
        return $query->where('is_test', false)->where('direction', 'outbound')->where('status', '!=', 'cancelled');
    }
}
