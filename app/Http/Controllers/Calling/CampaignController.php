<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Numbers\CallingNumbers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\StoreCampaignRequest;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\Contact;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('calling/Campaigns', [
            'campaigns' => Campaign::query()->with('agent:id,name')->withCount([
                'campaignContacts as total',
                'campaignContacts as pending' => fn ($q) => $q->where('status', 'pending'),
                'campaignContacts as completed' => fn ($q) => $q->whereIn('status', ['completed', 'exhausted']),
            ])->latest()->get(),
            'agents' => Agent::query()->where('status', 'published')->get(['id', 'name']),
            'numbers' => app(CallingNumbers::class)->available($request->attributes->get('team')->id)
                ->map->only(['id', 'e164', 'label'])->values(),
            'defaults' => config('calling.defaults'),
            'contactCount' => Contact::query()->count(),
            'contacts' => Contact::query()->latest('id')->limit(100)->get(['id', 'name']),
            'testNumber' => CallingSetting::forTeam($request->attributes->get('team')->id)->test_number,
        ]);
    }

    public function store(StoreCampaignRequest $request)
    {
        $d = $request->validated();
        // Both ids must belong to this tenant: the scoped queries 404 otherwise.
        Agent::query()->findOrFail($d['agent_id']);
        if ($d['phone_number_id'] ?? null) {
            abort_unless(app(CallingNumbers::class)->available($request->attributes->get('team')->id)->contains('id', (int) $d['phone_number_id']), 404);
        }

        $campaign = Campaign::create(collect($d)->except('all_contacts')->all());
        if ($request->boolean('all_contacts')) {
            $campaign->attachContacts(Contact::query()->pluck('id')->all());
        }

        return back()->with('success', 'Campaign created as a draft. Start it when you are ready.');
    }

    public function addContacts(Request $request, Campaign $campaign)
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $campaign->attachContacts($ids);

        return back()->with('success', count($ids).' contacts added.');
    }

    public function start(Campaign $campaign)
    {
        if (! $campaign->campaignContacts()->exists()) {
            return back()->with('error', 'Add contacts before starting.');
        }
        $campaign->update(['status' => 'running']);

        return back()->with('success', 'Campaign running. Calls follow your calling hours and limits.');
    }

    public function pause(Campaign $campaign)
    {
        $campaign->update(['status' => 'paused']);

        return back()->with('success', 'Campaign paused.');
    }
}
