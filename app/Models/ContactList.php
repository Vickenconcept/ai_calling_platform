<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A named group of contacts, such as "May leads", that a campaign can call. Every contact is in at least
 * one list; people who were not given one wait in the built-in "Unsorted" list.
 */
class ContactList extends Model
{
    use BelongsToTenant, HasFactory;

    public const DEFAULT_NAME = 'Unsorted';

    protected $guarded = [];

    /** The list for people who have not been given one. Made when first needed. */
    public static function unsorted(int $teamId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(['team_id' => $teamId, 'name' => self::DEFAULT_NAME]);
    }

    public function isDefault(): bool
    {
        return $this->name === self::DEFAULT_NAME;
    }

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

    /**
     * Takes people out of this list, except those it is the only list of: they stay, so nobody is left in no list.
     *
     * @param  list<int>  $contactIds
     * @return array{removed: int, kept: int}
     */
    public function detachContacts(array $contactIds): array
    {
        $table = static::query()->getConnection()->table('contact_contact_list');
        $onlyHere = $table->clone()->whereIn('contact_id', $contactIds)->where('contact_list_id', $this->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_contact_list as other')
                ->whereColumn('other.contact_id', 'contact_contact_list.contact_id')->where('other.contact_list_id', '!=', $this->id))
            ->pluck('contact_id')->all();
        $removable = array_values(array_diff($contactIds, $onlyHere));
        $this->contacts()->detach($removable);

        return ['removed' => count($removable), 'kept' => count($onlyHere)];
    }

    /** People who are in this list and no other. They move to "Unsorted" when the list goes. */
    public function deleteKeepingPeople(): void
    {
        $orphans = $this->contacts()->withoutGlobalScopes()
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_contact_list as other')
                ->whereColumn('other.contact_id', 'contacts.id')->where('other.contact_list_id', '!=', $this->id))
            ->pluck('contacts.id')->all();

        if ($orphans) {
            self::unsorted((int) $this->team_id)->attachContacts($orphans);
        }
        $this->delete();
    }
}
