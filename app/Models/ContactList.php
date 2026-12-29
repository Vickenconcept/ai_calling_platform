<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A named group of contacts, such as "May leads", that a campaign can call. */
class ContactList extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'contact_contact_list')->withTimestamps();
    }

    /**
     * One statement per 500 contacts. People already in the list stay as they are.
     *
     * @param  list<int>  $contactIds  Already checked to belong to this workspace.
     */
    public function attachContacts(array $contactIds): void
    {
        $now = now();

        foreach (array_chunk($contactIds, 500) as $chunk) {
            static::query()->getConnection()->table('contact_contact_list')->insertOrIgnore(array_map(fn (int $id): array => [
                'contact_list_id' => $this->id, 'contact_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
        }
    }
}
