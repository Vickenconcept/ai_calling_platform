<?php

namespace App\Models;

use App\Calling\Enums\ConsentStatus;
use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['do_not_call' => 'boolean', 'meta' => 'array', 'consent_at' => 'datetime'];
    }

    public function addToDoNotCall(string $source): void
    {
        $this->update(['do_not_call' => true]);
        Suppression::firstOrCreate(['phone_e164' => $this->phone_e164], ['reason' => 'manual', 'source' => $source]);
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

    public function consentEvents(): HasMany
    {
        return $this->hasMany(ConsentEvent::class);
    }
}
