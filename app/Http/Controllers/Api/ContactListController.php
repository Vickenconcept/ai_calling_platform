<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContactListResource;
use App\Models\Contact;
use App\Models\ContactList;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

#[Group('Contact lists', description: 'Named groups of contacts, like "May leads". Pick lists when you create a campaign so it calls only those people.', weight: 41)]
class ContactListController extends Controller
{
    /**
     * List contact lists
     *
     * Alphabetical, each with `contacts_count`.
     */
    public function index(): AnonymousResourceCollection
    {
        return ContactListResource::collection(ContactList::query()->withCount('contacts')->orderBy('name')->get());
    }

    /**
     * Create a list
     *
     * Answers `422` when the workspace already has a list with that name.
     *
     * @response 201 ContactListResource
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $request->attributes->get('team')->id)]]);
        $list = ContactList::create(['name' => trim($data['name'])]);

        return (new ContactListResource($list))->response()->setStatusCode(201);
    }

    /**
     * Add contacts to a list
     *
     * People already in the list, and ids that are not in the workspace, are skipped. `added` counts the contacts found.
     */
    public function addContacts(Request $request, ContactList $list): JsonResponse
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $list->attachContacts($ids);

        return response()->json(['added' => count($ids)]);
    }
}
