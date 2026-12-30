<?php

namespace App\Models;

use App\Calling\Enums\ConsentStatus;
use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Contact extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['do_not_call' => 'boolean', 'meta' => 'array', 'consent_at' => 'datetime'];
    }

    /** Everyone who must not be called, whichever way it was recorded. */
    public function scopeBlocked(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->where('do_not_call', true)->orWhere('consent_status', ConsentStatus::Revoked->value)
            ->orWhereIn('phone_e164', Suppression::query()->select('phone_e164')));
    }

    public function scopeCallable(Builder $query): void
    {
        $query->where('do_not_call', false)->where('consent_status', '!=', ConsentStatus::Revoked->value)
            ->whereNotIn('phone_e164', Suppression::query()->select('phone_e164'));
    }

    /** Takes someone off do-not-call because they agreed again. Both the block and this agreement stay on record. */
    public function allowCalls(string $source, string $evidence): void
    {
        DB::transaction(function () use ($source, $evidence) {
            Suppression::query()->where('phone_e164', $this->phone_e164)->delete();
            $this->update(['do_not_call' => false]);
            $this->recordConsent(ConsentStatus::Granted, $source, $evidence);
        });
    }

    public function addToDoNotCall(string $source, string $reason = 'manual'): void
    {
        $this->update(['do_not_call' => true]);
        Suppression::firstOrCreate(['phone_e164' => $this->phone_e164], ['reason' => $reason, 'source' => $source]);
    }

    public function recordConsent(ConsentStatus $status, string $source, ?string $evidence): void
    {
        $this->update([
            'consent_status' => $status->value, 'consent_source' => $source, 'consent_evidence' => $evidence,
            'consent_at' => now(), 'do_not_call' => $status === ConsentStatus::Revoked ? true : $this->do_not_call,
        ]);
        $this->consentEvents()->create(['status' => $status->value, 'source' => $source, 'evidence' => $evidence, 'recorded_at' => now()]);
        if ($status === ConsentStatus::Revoked) {
            Suppression::firstOrCreate(['phone_e164' => $this->phone_e164], ['reason' => 'consent_revoked', 'source' => $source]);
        }
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ContactList::class, 'contact_contact_list')->withTimestamps();
    }

    public function calls(): HasMany
    {
        return $this->hasMany(Call::class);
    }

    public function consentEvents(): HasMany
    {
        return $this->hasMany(ConsentEvent::class);
    }
}
