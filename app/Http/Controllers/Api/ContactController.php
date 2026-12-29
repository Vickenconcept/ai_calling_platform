<?php

namespace App\Http\Controllers\Api;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Campaigns\ContactLists;
use App\Calling\Enums\ConsentStatus;
use App\Calling\Support\PhoneRegions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContactResource;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

#[Group('Contacts', description: 'The people your agents call. Every number is stored in international form (E.164, such as +2348031234567), and the do-not-call and consent rules apply before any call is placed.', weight: 40)]
class ContactController extends Controller
{
    /**
     * List contacts
     *
     * Newest first, 25 per page. Use `q` to search by name or phone number.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('q')->toString();

        return ContactResource::collection(Contact::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where->where('name', 'like', "%{$search}%")->orWhere('phone_e164', 'like', "%{$search}%")))
            ->latest()->paginate(25)->withQueryString());
    }

    /**
     * Add a contact
     *
     * Goes through the same checks as a CSV row: the number is read in international form (or as a local
     * number, once the workspace's country is set), and a number on the do-not-call list stays blocked. Sending a number
     * that already exists updates that contact and answers `200`; a new one answers `201`.
     *
     * @response 201 ContactResource
     */
    public function store(Request $request, ContactImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191'],
            'company' => ['nullable', 'string', 'max:191'],
            'country' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'timezone'],
            'language' => ['nullable', 'string', 'max:10'],
            /** Whether the person agreed to be called. Leave it out when you do not know. */
            'consent' => ['nullable', 'boolean'],
            'consent_source' => ['nullable', 'string', 'max:120'],
        ]);
        $teamId = $request->attributes->get('team')->id;

        $cell = fn (mixed $value) => '"'.str_replace(['"', "\r", "\n"], ['""', ' ', ' '], (string) $value).'"';
        $columns = ['phone', 'name', 'email', 'company', 'country', 'timezone', 'language', 'consent', 'consent_source'];
        $consent = array_key_exists('consent', $data) && $data['consent'] !== null ? ($data['consent'] ? 'yes' : 'no') : '';
        $row = array_map(fn (string $column) => $cell($column === 'consent' ? $consent : ($data[$column] ?? '')), $columns);

        $result = $importer->import($teamId, implode(',', $columns)."\n".implode(',', $row), 'api');
        if ($result['invalid']) {
            throw ValidationException::withMessages(['phone' => 'That does not look like a phone number. Send it with the country code, like +234.']);
        }

        $phone = PhoneRegions::normalize($data['phone'], CallingSetting::forTeam($teamId)->country);
        $contact = Contact::query()->where('phone_e164', $phone)->firstOrFail();

        return (new ContactResource($contact))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /**
     * Get a contact
     */
    public function show(Contact $contact): ContactResource
    {
        return new ContactResource($contact);
    }

    /**
     * Update a contact
     *
     * Changes the details of a person. The phone number cannot be changed: add a new contact instead.
     * Consent and do-not-call have their own endpoints, because each change is recorded.
     */
    public function update(Request $request, Contact $contact): ContactResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'company' => ['sometimes', 'nullable', 'string', 'max:191'],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
            'preferred_language' => ['sometimes', 'nullable', 'string', 'max:10'],
        ]);
        $contact->update($data);

        return new ContactResource($contact->refresh());
    }

    /**
     * Import contacts from a CSV file
     *
     * The first row must name the columns. Only `phone` is required; `name`, `email`, `company`, `country`,
     * `timezone`, `language`, `consent` (yes or no) and `consent_source` are also read. At most 5 MB. Send `list_id`, or `new_list` with a name, to put everyone in the file into a list.
     *
     * @response array{created: int, updated: int, invalid: int, errors: string[]}
     */
    public function import(Request $request, ContactImporter $importer, ContactLists $lists): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'], 'list_id' => ['nullable', 'integer'], 'new_list' => ['nullable', 'string', 'max:120']]);
        $list = $lists->choose($request->integer('list_id') ?: null, $request->input('new_list'));
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()), 'csv', null, $list?->id);

        return response()->json(['created' => $result['created'], 'updated' => $result['updated'], 'invalid' => $result['invalid'], 'errors' => array_slice($result['errors'], 0, 10)]);
    }

    /**
     * Delete a contact
     *
     * Removes the person and their place in campaigns. Past calls stay in the history, and a number on the do-not-call list stays blocked. Answers `422` while they are on a call.
     */
    public function destroy(Contact $contact): JsonResponse
    {
        if (Call::query()->active()->where('contact_id', $contact->id)->exists()) {
            throw ValidationException::withMessages(['contact' => 'They are on a call right now. Try again when it ends.']);
        }
        $contact->delete();

        return response()->json(status: 204);
    }

    /**
     * Put a contact on the do-not-call list
     *
     * The person is never called again, by any campaign. This cannot be undone through the API.
     */
    public function doNotCall(Contact $contact): ContactResource
    {
        $contact->addToDoNotCall('app');

        return new ContactResource($contact->refresh());
    }

    /**
     * Record consent
     *
     * Says whether the person agreed (`granted`) or withdrew (`revoked`) permission to be called. Each change
     * is kept as a dated record. Revoking also puts the person on the do-not-call list.
     */
    public function consent(Request $request, Contact $contact): ContactResource
    {
        $data = $request->validate(['status' => ['required', 'in:granted,revoked'], 'source' => ['nullable', 'string', 'max:120'], 'evidence' => ['nullable', 'string', 'max:1000']]);
        $contact->recordConsent(ConsentStatus::from($data['status']), $data['source'] ?? 'app', $data['evidence'] ?? null);

        return new ContactResource($contact->refresh());
    }
}
