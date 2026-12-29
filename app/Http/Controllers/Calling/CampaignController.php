<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\CampaignAudience;
use App\Calling\Campaigns\CampaignCreator;
use App\Calling\Numbers\CallingNumbers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\StoreCampaignRequest;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Http\JsonResponse;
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
            'lists' => ContactList::query()->withCount('contacts')->orderBy('name')->get(['id', 'name']),
            'people' => Contact::query()->latest('id')->limit(300)->get(['id', 'name', 'phone_e164']),
            'testNumber' => CallingSetting::forTeam($request->attributes->get('team')->id)->test_number,
        ]);
    }

    public function store(StoreCampaignRequest $request, CampaignCreator $creator)
    {
        $made = $creator->create($request->attributes->get('team')->id, $request->validated());

        return back()->with('success', $made['added']
            ? "Campaign created as a draft with {$made['added']} people".($made['skipped'] ? " ({$made['skipped']} skipped: do not call or opted out)" : '').'. Start it when you are ready.'
            : 'Campaign created as a draft. Add people to it, then start it.');
    }

    /** How many people the chosen lists and contacts would call, and how many are left out. */
    public function audience(Request $request, CampaignAudience $audience): JsonResponse
    {
        $data = $request->validate([
            'contact_list_ids' => ['sometimes', 'array', 'max:100'], 'contact_list_ids.*' => ['integer'],
            'contact_ids' => ['sometimes', 'array', 'max:1000'], 'contact_ids.*' => ['integer'],
        ]);
        $people = $audience->resolve(array_map('intval', $data['contact_list_ids'] ?? []), array_map('intval', $data['contact_ids'] ?? []));

        return response()->json(['will_call' => count($people['ids']), 'skipped' => $people['skipped']]);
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
