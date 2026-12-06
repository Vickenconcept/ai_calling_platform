<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Suppression;
use Illuminate\Http\Request;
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

    public function import(Request $request, ContactImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()));

        return back()->with('success', "{$result['created']} added, {$result['updated']} updated, {$result['invalid']} invalid.")
            ->with('import_errors', array_slice($result['errors'], 0, 10));
    }

    public function doNotCall(Contact $contact)
    {
        $contact->update(['do_not_call' => true]);
        Suppression::firstOrCreate(['phone_e164' => $contact->phone_e164], ['reason' => 'manual', 'source' => 'dashboard']);

        return back()->with('success', 'Added to the do-not-call list.');
    }

    public function consent(Request $request, Contact $contact)
    {
        $data = $request->validate(['status' => ['required', 'in:granted,revoked'], 'source' => ['nullable', 'string', 'max:120'], 'evidence' => ['nullable', 'string', 'max:1000']]);
        $status = ConsentStatus::from($data['status']);
        $source = $data['source'] ?? 'dashboard';

        $contact->update([
            'consent_status' => $status->value, 'consent_source' => $source, 'consent_evidence' => $data['evidence'] ?? null,
            'consent_at' => now(), 'do_not_call' => $status === ConsentStatus::Revoked ? true : $contact->do_not_call,
        ]);
        $contact->consentEvents()->create(['status' => $status->value, 'source' => $source, 'evidence' => $data['evidence'] ?? null, 'recorded_at' => now()]);
        if ($status === ConsentStatus::Revoked) {
            Suppression::firstOrCreate(['phone_e164' => $contact->phone_e164], ['reason' => 'consent_revoked', 'source' => 'dashboard']);
        }

        return back()->with('success', 'Consent recorded.');
    }
}
