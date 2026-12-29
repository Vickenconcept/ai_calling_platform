<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Campaigns\ContactLists;
use App\Calling\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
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
        $list = $request->integer('list') ?: null;

        return Inertia::render('calling/Contacts', [
            'contacts' => Contact::query()
                ->when($list, fn ($q) => $q->whereIn('id', fn ($sub) => $sub->select('contact_id')->from('contact_contact_list')->where('contact_list_id', $list)))
                ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%")))
                ->latest()->paginate(25)->withQueryString(),
            'lists' => ContactList::query()->withCount('contacts')->orderBy('name')->get(['id', 'name']),
            'everyone' => Contact::query()->count(),
            'suppressed' => Suppression::query()->count(),
            'filters' => ['q' => $request->query('q'), 'list' => $list],
        ]);
    }

    public function store(Request $request, ContactImporter $importer, ContactLists $lists)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:191'],
            'phone' => ['required', 'string', 'max:32'],
            'consent' => ['boolean'],
            'list_id' => ['nullable', 'integer'],
            'new_list' => ['nullable', 'string', 'max:120'],
        ]);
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
            'list_id' => ['nullable', 'integer'],
            'new_list' => ['nullable', 'string', 'max:120'],
        ]);
        $list = $lists->choose($request->integer('list_id') ?: null, $request->input('new_list'));
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()), 'csv', null, $list?->id);

        return back()->with('success', "{$result['created']} added, {$result['updated']} updated, {$result['invalid']} invalid".($list ? ", all valid ones put in \"{$list->name}\"." : '.'))
            ->with('import_errors', array_slice($result['errors'], 0, 10));
    }

    public function doNotCall(Contact $contact)
    {
        $contact->addToDoNotCall('dashboard');

        return back()->with('success', 'Added to the do-not-call list.');
    }

    public function consent(Request $request, Contact $contact)
    {
        $data = $request->validate(['status' => ['required', 'in:granted,revoked'], 'source' => ['nullable', 'string', 'max:120'], 'evidence' => ['nullable', 'string', 'max:1000']]);
        $contact->recordConsent(ConsentStatus::from($data['status']), $data['source'] ?? 'dashboard', $data['evidence'] ?? null);

        return back()->with('success', 'Consent recorded.');
    }
}
