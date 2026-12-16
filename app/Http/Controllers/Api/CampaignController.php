<?php

namespace App\Http\Controllers\Api;

use App\Calling\Numbers\CallingNumbers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\StoreCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class CampaignController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CampaignResource::collection(Campaign::query()->with('agent:id,name')->withCount([
            'campaignContacts as total',
            'campaignContacts as pending' => fn ($query) => $query->where('status', 'pending'),
            'campaignContacts as completed' => fn ($query) => $query->whereIn('status', ['completed', 'exhausted']),
        ])->latest()->paginate(25));
    }

    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $data = $request->validated();
        // Both ids must belong to this tenant: the scoped queries 404 otherwise.
        Agent::query()->findOrFail($data['agent_id']);
        if ($data['phone_number_id'] ?? null) {
            abort_unless(app(CallingNumbers::class)->available($request->attributes->get('team')->id)->contains('id', (int) $data['phone_number_id']), 404);
        }

        $campaign = Campaign::create(collect($data)->except('all_contacts')->all());
        if ($request->boolean('all_contacts')) {
            $campaign->attachContacts(Contact::query()->pluck('id')->all());
        }

        return (new CampaignResource($campaign->refresh()))->response()->setStatusCode(201);
    }

    public function addContacts(Request $request, Campaign $campaign): JsonResponse
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $campaign->attachContacts($ids);

        return response()->json(['added' => count($ids)]);
    }

    public function start(Campaign $campaign): CampaignResource
    {
        if (! $campaign->campaignContacts()->exists()) {
            throw ValidationException::withMessages(['campaign' => 'Add contacts before starting.']);
        }
        $campaign->update(['status' => 'running']);

        return new CampaignResource($campaign);
    }

    public function pause(Campaign $campaign): CampaignResource
    {
        $campaign->update(['status' => 'paused']);

        return new CampaignResource($campaign);
    }
}
