<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lists group contacts ("May leads") so a campaign calls a chosen group, not everyone. */
class ContactListController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $request->attributes->get('team')->id)]]);
        $list = ContactList::create(['name' => trim($data['name'])]);

        return back()->with('success', "List \"{$list->name}\" created.");
    }

    public function update(Request $request, ContactList $list)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $list->team_id)->ignore($list->id)]]);
        $list->update(['name' => trim($data['name'])]);

        return back()->with('success', 'List renamed.');
    }

    /** The people stay in your contacts. Campaigns already made keep who they have. */
    public function destroy(ContactList $list)
    {
        $list->delete();

        return back()->with('success', 'List deleted. The people are still in your contacts.');
    }

    public function addContacts(Request $request, ContactList $list)
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $list->attachContacts($ids);

        return back()->with('success', count($ids).' added to "'.$list->name.'".');
    }

    public function removeContacts(Request $request, ContactList $list)
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $list->contacts()->detach($ids);

        return back()->with('success', count($ids).' removed from "'.$list->name.'".');
    }
}
