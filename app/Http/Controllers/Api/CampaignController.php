<?php

namespace App\Http\Controllers\Api;

use App\Calling\Numbers\CallingNumbers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\StoreCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\Contact;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

#[Group('Campaigns', description: 'A campaign is one agent calling a list of contacts, within calling hours, at a pace you set.', weight: 45)]
class CampaignController extends Controller
{
    /**
     * List campaigns
     *
     * Newest first, 25 per page. Each campaign carries `total`, `pending` and `completed` counts of its contacts.
     */
    public function index(): AnonymousResourceCollection
    {
        return CampaignResource::collection(Campaign::query()->with('agent:id,name')->withCount([
            'campaignContacts as total',
            'campaignContacts as pending' => fn ($query) => $query->where('status', 'pending'),
            'campaignContacts as completed' => fn ($query) => $query->whereIn('status', ['completed', 'exhausted']),
        ])->latest()->paginate(25));
    }

    /**
     * Create a campaign
     *
     * Creates it paused. It calls nobody until you add contacts and **Start** it. Send `all_contacts: true` to add every contact in the workspace. The agent and the phone number must belong to the workspace.
     *
     * @response 201 CampaignResource
     */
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

    /**
     * Add contacts to a campaign
     *
     * Contacts already in the campaign, and ids that are not in the workspace, are skipped. `added` counts the ones attached.
     */
    public function addContacts(Request $request, Campaign $campaign): JsonResponse
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $campaign->attachContacts($ids);

        return response()->json(['added' => count($ids)]);
    }

    /**
     * Start a campaign
     *
     * The campaign begins calling inside its calling hours and days. Answers `422` if it has no contacts yet.
     */
    public function start(Campaign $campaign): CampaignResource
    {
        if (! $campaign->campaignContacts()->exists()) {
            throw ValidationException::withMessages(['campaign' => 'Add contacts before starting.']);
        }
        $campaign->update(['status' => 'running']);

        return new CampaignResource($campaign);
    }

    /**
     * Pause a campaign
     *
     * Calls that are already ringing finish; no new ones start until it is started again.
     */
    public function pause(Campaign $campaign): CampaignResource
    {
        $campaign->update(['status' => 'paused']);

        return new CampaignResource($campaign);
    }
}
