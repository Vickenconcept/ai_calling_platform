<?php

use App\Models\ContactList;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A contact never stands alone: anyone not yet in a list goes into that workspace's "Unsorted" list. */
    public function up(): void
    {
        $teams = DB::table('contacts')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_contact_list')->whereColumn('contact_contact_list.contact_id', 'contacts.id'))
            ->distinct()->pluck('team_id');

        foreach ($teams as $teamId) {
            $list = ContactList::unsorted((int) $teamId);
            $ids = DB::table('contacts')->where('team_id', $teamId)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_contact_list')->whereColumn('contact_contact_list.contact_id', 'contacts.id'))
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $list->attachContacts($ids);
        }
    }

    public function down(): void
    {
        // Nothing to undo: moving people into a list loses nothing.
    }
};
