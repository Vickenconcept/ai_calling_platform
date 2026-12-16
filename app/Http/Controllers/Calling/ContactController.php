<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Suppression;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('calling/Contacts', [
            'contacts' => Contact::query()->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%")))
                ->latest()->paginate(25)->withQueryString(),
            'suppressed' => Suppression::query()->count(),
            'filters' => ['q' => $request->query('q')],
        ]);
    }

    public function store(Request $request, ContactImporter $importer)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:191'],
            'phone' => ['required', 'string', 'max:32'],
            'consent' => ['boolean'],
        ]);
        $teamId = $request->attributes->get('team')->id;

        // One person goes through the same rules as a CSV row: number format, consent and do-not-call.
        $cell = fn (?string $value) => '"'.str_replace(['"', "\r", "\n"], ['""', ' ', ' '], (string) $value).'"';
        $csv = "phone,name,consent\n".implode(',', [$cell($data['phone']), $cell($data['name'] ?? ''), $cell(($data['consent'] ?? false) ? 'yes' : '')]);
        $result = $importer->import($teamId, $csv, 'manual');

        if ($result['invalid']) {
            throw ValidationException::withMessages(['phone' => 'That does not look like a phone number. Try it with the country code, like +234.']);
        }

        return back()->with('success', $result['created'] ? 'Contact added.' : 'That number was already in your contacts. It is updated.');
    }

    public function import(Request $request, ContactImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()));

        return back()->with('success', "{$result['created']} added, {$result['updated']} updated, {$result['invalid']} invalid.")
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
