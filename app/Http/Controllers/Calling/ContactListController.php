<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lists group contacts ("May leads") so a campaign calls a chosen group. Everyone is in at least one list. */
class ContactListController extends Controller
{
    public function show(Request $request, ContactList $list): Response
    {
        return Inertia::render('calling/ContactList', [
            'list' => ['id' => $list->id, 'name' => $list->name, 'is_default' => $list->isDefault(), 'created_at' => $list->created_at],
            'contacts' => $list->contacts()
                ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%")))
                ->with('lists:contact_lists.id,contact_lists.name')
                ->latest('contact_contact_list.created_at')->paginate(25)->withQueryString(),
            'listOptions' => ContactList::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'filters' => ['q' => $request->query('q')],
        ]);
    }

    /** People who could be added to this list: the first matches that are not in it yet. */
    public function candidates(Request $request, ContactList $list): JsonResponse
    {
        $people = Contact::query()
            ->whereNotIn('id', fn ($sub) => $sub->select('contact_id')->from('contact_contact_list')->where('contact_list_id', $list->id))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%")))
            ->latest('id')->limit(30)->get(['id', 'name', 'phone_e164']);

        return response()->json(['data' => $people]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $request->attributes->get('team')->id)]]);
        $list = ContactList::create(['name' => trim($data['name'])]);

        return back()->with('success', "List \"{$list->name}\" created.");
    }

    public function update(Request $request, ContactList $list)
    {
        if ($list->isDefault()) {
            return back()->with('error', 'This list keeps people who are in no other list, so its name stays.');
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $list->team_id)->ignore($list->id)]]);
        $list->update(['name' => trim($data['name'])]);

        return back()->with('success', 'List renamed.');
    }

    /** People only in this list move to "Unsorted". Campaigns already made keep who they have. */
    public function destroy(ContactList $list)
    {
        if ($list->isDefault() && $list->contacts()->exists()) {
            return back()->with('error', 'Unsorted holds people who are in no other list. Move them into a list first, then it can go.');
        }
        $list->deleteKeepingPeople();

        return to_route('calling.contacts.index')->with('success', 'List deleted. The people are still in your contacts.');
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
        $result = $list->detachContacts($ids);

        $message = "{$result['removed']} taken out of \"{$list->name}\".";
        if ($result['kept']) {
            $message .= " {$result['kept']} stayed because this is their only list. Add them to another list first.";
        }

        return back()->with($result['removed'] || ! $result['kept'] ? 'success' : 'error', $message);
    }
}
