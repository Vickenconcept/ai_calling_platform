<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['calling_days' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @param  list<int>  $contactIds  Already checked to belong to this workspace. */
    public function attachContacts(array $contactIds): void
    {
        foreach ($contactIds as $id) {
            CampaignContact::firstOrCreate(['campaign_id' => $this->id, 'contact_id' => $id], ['team_id' => $this->team_id]);
        }
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function phoneNumber(): BelongsTo
    {
        return $this->belongsTo(PhoneNumber::class);
    }

    public function campaignContacts(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    public function calls(): HasMany
    {
        return $this->hasMany(Call::class);
    }
}
