<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Campaigns\ContactLists;
use App\Calling\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->query('view') === 'people' ? 'people' : 'lists';
        $search = $request->query('q');
        $like = fn ($q, string $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%"));

        return Inertia::render('calling/Contacts', [
            'view' => $view,
            'lists' => $view === 'lists' ? ContactList::query()->withCount('contacts')
                ->when($search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
                ->latest('id')->paginate(10)->withQueryString() : null,
            'contacts' => $view === 'people' ? Contact::query()->with('lists:contact_lists.id,contact_lists.name')
                ->when($search, $like)->latest()->paginate(25)->withQueryString() : null,
            'listOptions' => ContactList::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'listCount' => ContactList::query()->count(),
            'everyone' => Contact::query()->count(),
            'suppressed' => Suppression::query()->count(),
            'filters' => ['q' => $search],
        ]);
    }

    public function store(Request $request, ContactImporter $importer, ContactLists $lists)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:191'],
            'phone' => ['required', 'string', 'max:32'],
            'consent' => ['boolean'],
            'list_id' => ['nullable', 'integer', 'required_without:new_list'],
            'new_list' => ['nullable', 'string', 'max:120', 'required_without:list_id'],
        ], ['list_id.required_without' => 'Choose a list for this person, or name a new one.']);
        $teamId = $request->attributes->get('team')->id;
        $list = $lists->choose($data['list_id'] ?? null, $data['new_list'] ?? null);

        // One person goes through the same rules as a CSV row: number format, consent and do-not-call.
        $cell = fn (?string $value) => '"'.str_replace(['"', "\r", "\n"], ['""', ' ', ' '], (string) $value).'"';
        $csv = "phone,name,consent\n".implode(',', [$cell($data['phone']), $cell($data['name'] ?? ''), $cell(($data['consent'] ?? false) ? 'yes' : '')]);
        $result = $importer->import($teamId, $csv, 'manual', null, $list?->id);

        if ($result['invalid']) {
            throw ValidationException::withMessages(['phone' => 'That does not look like a phone number. Try it with the country code, like +234.']);
        }

        return back()->with('success', $result['created'] ? 'Contact added.' : 'That number was already in your contacts. It is updated.');
    }

    public function import(Request $request, ContactImporter $importer, ContactLists $lists)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'list_id' => ['nullable', 'integer', 'required_without:new_list'],
            'new_list' => ['nullable', 'string', 'max:120', 'required_without:list_id'],
        ], ['list_id.required_without' => 'Choose a list for these people, or name a new one.']);
        $list = $lists->choose($request->integer('list_id') ?: null, $request->input('new_list'));
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()), 'csv', null, $list?->id);

        if (! $result['created'] && ! $result['updated']) {
            return back()->with('error', 'Nobody was added. '.($result['errors'][0] ?? 'The file has no rows.'))->with('import_errors', array_slice($result['errors'], 0, 10));
        }

        return back()->with('success', "{$result['created']} added, {$result['updated']} updated, {$result['invalid']} invalid".($list ? ", all valid ones put in \"{$list->name}\"." : '.'))
            ->with('import_errors', array_slice($result['errors'], 0, 10));
    }

    /** Removes the person and their place in campaigns. Past calls stay, and so does a request never to be called. */
    public function destroy(Contact $contact)
    {
        if (Call::query()->active()->where('contact_id', $contact->id)->exists()) {
            return back()->with('error', 'They are on a call right now. Try again when it ends.');
        }
        $contact->delete();

        return back()->with('success', 'Contact deleted.');
    }

    public function doNotCall(Contact $contact)
    {
        $contact->addToDoNotCall('dashboard');

        return back()->with('success', 'Added to the do-not-call list.');
    }

    /** They agreed again after being blocked. The block and this agreement both stay on record. */
    public function allow(Request $request, Contact $contact)
    {
        $request->validate(['agreed' => ['required', 'accepted']]);
        $contact->allowCalls('dashboard', "Confirmed on the website by {$request->user()->name} ({$request->user()->email})");

        return back()->with('success', 'They can be called again.');
    }

    public function consent(Request $request, Contact $contact)
    {
        $data = $request->validate(['status' => ['required', 'in:granted,revoked'], 'source' => ['nullable', 'string', 'max:120'], 'evidence' => ['nullable', 'string', 'max:1000']]);
        $contact->recordConsent(ConsentStatus::from($data['status']), $data['source'] ?? 'dashboard', $data['evidence'] ?? null);

        return back()->with('success', 'Consent recorded.');
    }
}
