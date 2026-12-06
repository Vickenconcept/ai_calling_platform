<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\PhoneNumber;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('calling/Campaigns', [
            'campaigns' => Campaign::query()->with('agent:id,name')->withCount([
                'campaignContacts as total',
                'campaignContacts as pending' => fn ($q) => $q->where('status', 'pending'),
                'campaignContacts as completed' => fn ($q) => $q->whereIn('status', ['completed', 'exhausted']),
            ])->latest()->get(),
            'agents' => Agent::query()->where('status', 'published')->get(['id', 'name']),
            'numbers' => PhoneNumber::query()->where('status', 'active')->get(['id', 'e164', 'label']),
            'defaults' => config('calling.defaults'),
            'contactCount' => Contact::query()->count(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'agent_id' => ['required', 'integer'],
            'phone_number_id' => ['required', 'integer'],
            'timezone' => ['required', 'timezone'],
            'calling_hours_start' => ['required', 'date_format:H:i'],
            'calling_hours_end' => ['required', 'date_format:H:i', 'after:calling_hours_start'],
            'calling_days' => ['required', 'array', 'min:1'], 'calling_days.*' => ['integer', 'between:1,7'],
            'max_concurrent' => ['required', 'integer', 'between:1,50'],
            'daily_call_limit' => ['required', 'integer', 'between:1,10000'],
            'calls_per_minute' => ['required', 'integer', 'between:1,120'],
            'max_attempts' => ['required', 'integer', 'between:1,10'],
            'retry_interval_minutes' => ['required', 'integer', 'between:5,10080'],
            'starts_at' => ['nullable', 'date'],
            'all_contacts' => ['sometimes', 'boolean'],
        ]);
        // Both ids must belong to this tenant: the scoped queries 404 otherwise.
        Agent::query()->findOrFail($d['agent_id']);
        PhoneNumber::query()->findOrFail($d['phone_number_id']);

        $campaign = Campaign::create(collect($d)->except('all_contacts')->all());
        if ($request->boolean('all_contacts')) {
            $this->attach($campaign, Contact::query()->pluck('id')->all());
        }

        return back()->with('success', 'Campaign created as a draft. Start it when you are ready.');
    }

    public function addContacts(Request $request, Campaign $campaign)
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $this->attach($campaign, $ids);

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

    /** @param  list<int>  $contactIds */
    private function attach(Campaign $campaign, array $contactIds): void
    {
        foreach ($contactIds as $id) {
            CampaignContact::firstOrCreate(['campaign_id' => $campaign->id, 'contact_id' => $id], ['team_id' => $campaign->team_id]);
        }
    }
}
