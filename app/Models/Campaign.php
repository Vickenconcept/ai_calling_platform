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
        return ['calling_days' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'setup' => 'array', 'consent_confirmed_at' => 'datetime'];
    }

    /**
     * One statement per 500 contacts, not two per contact, so a big list does not hold up the request.
     * Those already in the campaign are left as they are.
     *
     * @param  list<int>  $contactIds  Already checked to belong to this workspace.
     */
    public function attachContacts(array $contactIds): void
    {
        $now = now();

        foreach (array_chunk($contactIds, 500) as $chunk) {
            CampaignContact::query()->insertOrIgnore(array_map(fn (int $id): array => [
                'team_id' => $this->team_id, 'campaign_id' => $this->id, 'contact_id' => $id,
                'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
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
