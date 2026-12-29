<?php

namespace App\Calling\Campaigns;

use App\Models\ContactList;

/** Picks the list an import or a new contact goes into: an existing one of this workspace, or a new one by name. */
class ContactLists
{
    public function choose(?int $listId, ?string $newName): ?ContactList
    {
        $newName = trim((string) $newName);
        if ($newName !== '') {
            return ContactList::query()->firstOrCreate(['name' => mb_substr($newName, 0, 120)]);
        }

        return $listId ? ContactList::query()->findOrFail($listId) : null;
    }
}
