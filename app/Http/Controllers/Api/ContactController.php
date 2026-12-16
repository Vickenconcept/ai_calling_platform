<?php

namespace App\Http\Controllers\Api;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('q')->toString();

        return ContactResource::collection(Contact::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where->where('name', 'like', "%{$search}%")->orWhere('phone_e164', 'like', "%{$search}%")))
            ->latest()->paginate(25)->withQueryString());
    }

    public function import(Request $request, ContactImporter $importer): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $result = $importer->import($request->attributes->get('team')->id, (string) file_get_contents($request->file('file')->getRealPath()));

        return response()->json(['created' => $result['created'], 'updated' => $result['updated'], 'invalid' => $result['invalid'], 'errors' => array_slice($result['errors'], 0, 10)]);
    }

    public function doNotCall(Contact $contact): ContactResource
    {
        $contact->addToDoNotCall('app');

        return new ContactResource($contact->refresh());
    }

    public function consent(Request $request, Contact $contact): ContactResource
    {
        $data = $request->validate(['status' => ['required', 'in:granted,revoked'], 'source' => ['nullable', 'string', 'max:120'], 'evidence' => ['nullable', 'string', 'max:1000']]);
        $contact->recordConsent(ConsentStatus::from($data['status']), $data['source'] ?? 'app', $data['evidence'] ?? null);

        return new ContactResource($contact->refresh());
    }
}
