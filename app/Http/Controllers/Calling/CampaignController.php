<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Campaigns\CampaignAudience;
use App\Calling\Campaigns\CampaignCreator;
use App\Calling\Campaigns\CampaignHold;
use App\Calling\Compliance\ComplianceGate;
use App\Calling\Enums\CallOutcome;
use App\Calling\Mobile\CampaignForms;
use App\Calling\Mobile\Spending;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Support\BackgroundWork;
use App\Calling\Support\CsvExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\StoreCampaignRequest;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('calling/Campaigns', [
            'campaigns' => Campaign::query()->with('agent:id,name,use_case')->withCount([
                'campaignContacts as total',
                'campaignContacts as pending' => fn ($q) => $q->where('status', 'pending'),
                'campaignContacts as calling' => fn ($q) => $q->whereIn('status', ['queued', 'calling']),
                'campaignContacts as retrying' => fn ($q) => $q->where('status', 'pending')->where('attempts', '>', 0),
                'campaignContacts as completed' => fn ($q) => $q->whereIn('status', ['completed', 'exhausted']),
            ])->latest()->get(),
            'stalled' => $this->stalled($request),
            'agents' => Agent::query()->where('status', 'published')->get(['id', 'name', 'use_case']),
            'numbers' => app(CallingNumbers::class)->choices($request->attributes->get('team')->id, $request->user()->isPlatformAdmin()),
            'defaults' => config('calling.defaults'),
            'goals' => CampaignForms::goals(),
            'contactCount' => Contact::query()->count(),
            'contacts' => Contact::query()->latest('id')->limit(100)->get(['id', 'name']),
            'listCount' => ContactList::query()->count(),
            'testNumber' => CallingSetting::forTeam($request->attributes->get('team')->id)->test_number,
        ]);
    }

    public function store(StoreCampaignRequest $request, CampaignCreator $creator)
    {
        $made = $creator->create($request->attributes->get('team')->id, $request->validated());

        $left = array_filter([
            $made['skipped'] ? "{$made['skipped']} skipped: do not call or opted out" : null,
            $made['elsewhere'] ? "{$made['elsewhere']} left out: already in another campaign" : null,
        ]);
        $left = $left ? ' ('.implode('; ', $left).')' : '';

        return back()->with('success', $made['added']
            ? "Campaign created as a draft with {$made['added']} ".($made['added'] === 1 ? 'person' : 'people')."{$left}. Start it when you are ready."
            : "Campaign created as a draft with nobody in it{$left}. Add people to it, then start it.");
    }

    /** Finishes or corrects a draft. Once it has started, what people were called about stays as it was. */
    public function update(StoreCampaignRequest $request, Campaign $campaign, CampaignCreator $creator)
    {
        if ($campaign->status !== 'draft') {
            return back()->with('error', 'This campaign has started, so it cannot be changed.');
        }
        $creator->change($campaign, $request->validated());

        return back()->with('success', 'Draft saved.');
    }

    /** What is worth knowing before pressing Start. */
    public function estimate(Request $request, Campaign $campaign, Spending $spending): JsonResponse
    {
        $people = $campaign->campaignContacts()->where('status', 'pending')->count();

        return response()->json(['people' => $people] + $this->cost($request, $spending, $people));
    }

    /** @return array{cost_cents: int, short_cents: int|null} */
    private function cost(Request $request, Spending $spending, int $people): array
    {
        $estimate = $spending->estimate($request->attributes->get('team')->id, $people);

        return ['cost_cents' => $estimate['cost'], 'short_cents' => $estimate['shortfall']];
    }

    /** One campaign in detail: every person, what happened with them, and what happens next. */
    public function show(Request $request, Campaign $campaign, CampaignHold $hold): Response
    {
        $campaign->load('agent:id,name,status');
        $result = $this->resultFilter($request->query('result'));
        $search = $this->search($request);
        $rows = $this->peopleWhere($campaign, $result, $search)->with('contact:id,name,phone_e164,timezone')
            ->orderByRaw("case status when 'calling' then 0 when 'queued' then 1 when 'pending' then 2 else 3 end")->orderBy('id')
            ->paginate(25)->withQueryString();
        $calls = Call::query()->whereIn('campaign_contact_id', $rows->pluck('id'))->latest('id')
            ->get(['id', 'campaign_contact_id', 'status', 'outcome', 'duration_seconds', 'created_at'])->unique('campaign_contact_id')->keyBy('campaign_contact_id');
        $counts = $campaign->campaignContacts()->selectRaw('status, (attempts > 0) as tried, count(*) as n')->groupBy('status', 'tried')->get();
        $sum = fn (array $statuses, ?bool $tried = null) => (int) $counts->filter(fn ($r) => in_array($r->status, $statuses, true) && ($tried === null || (bool) $r->tried === $tried))->sum('n');

        return Inertia::render('calling/CampaignDetail', [
            'campaign' => $campaign->only(['id', 'name', 'status', 'calling_hours_start', 'calling_hours_end', 'timezone', 'max_attempts', 'retry_interval_minutes', 'brief']) + ['agent' => $campaign->agent?->name],
            'hold' => $hold->for($campaign),
            'stalled' => $this->stalled($request),
            'summary' => [
                'total' => $sum(['pending', 'queued', 'calling', 'completed', 'exhausted', 'skipped']),
                'calling' => $sum(['queued', 'calling']),
                'waiting' => $sum(['pending'], false),
                'retrying' => $sum(['pending'], true),
                'done' => $sum(['completed']),
                'gave_up' => $sum(['exhausted', 'skipped']),
            ],
            'result' => $result,
            'search' => $search,
            'results' => $this->resultCounts($campaign),
            'people' => $rows->through(fn ($cc) => [
                'id' => $cc->id,
                'name' => $cc->contact?->name,
                'phone' => $cc->contact?->phone_e164,
                'status' => $cc->status,
                'skip_reason' => $cc->skip_reason,
                'attempts' => $cc->attempts,
                'last_outcome' => $cc->last_outcome,
                'no_timezone' => $cc->status === 'pending' && $cc->contact && app(ComplianceGate::class)->timezoneFor($cc->contact) === null,
                'next_attempt_at' => $cc->next_attempt_at?->toIso8601String(),
                'call' => ($call = $calls->get($cc->id)) ? $call->only(['id', 'status', 'outcome', 'duration_seconds']) : null,
            ]),
        ]);
    }

    /** The people shown on the page, with the same filter, as a file. */
    public function export(Request $request, Campaign $campaign, CsvExport $csv): StreamedResponse
    {
        $team = $request->attributes->get('team');
        $zone = $csv->timezone($request, $team->id);
        $query = $this->peopleWhere($campaign, $this->resultFilter($request->query('result')), $this->search($request))->with(['contact:id,name,phone_e164', 'lastCall']);

        return $csv->download($team->id, $campaign->name.' people', ['Name', 'Phone', 'Status', 'Last result', 'Tries', "Last called ({$zone})", 'Last call seconds', "Next try ({$zone})", 'Summary'], $query, fn (CampaignContact $cc) => [
            $cc->contact?->name,
            $cc->contact?->phone_e164,
            match ($cc->status) {
                'pending' => $cc->attempts ? 'Will try again' : 'Not called yet',
                'queued', 'calling' => 'On a call now',
                'completed' => 'Done',
                'exhausted' => 'Gave up',
                default => ucfirst($cc->status),
            },
            CallOutcome::tryFrom((string) $cc->last_outcome)?->label(),
            $cc->attempts,
            $cc->lastCall?->created_at?->copy()->setTimezone($zone)->format('Y-m-d H:i'),
            $cc->lastCall?->duration_seconds,
            $cc->status === 'pending' ? $cc->next_attempt_at?->copy()->setTimezone($zone)->format('Y-m-d H:i') : null,
            $cc->lastCall?->summary,
        ]);
    }

    /**
     * Set while no campaign can call because the work behind the scenes has stopped. Only the platform's admin
     * is told which part and what to do; a customer just learns that it is not their doing.
     *
     * @return array{stopped: string|null, command: string|null}|null
     */
    private function stalled(Request $request): ?array
    {
        $work = BackgroundWork::status();
        if ($work['running']) {
            return null;
        }

        return $request->user()->isPlatformAdmin() ? ['stopped' => $work['stopped'], 'command' => $work['command']] : ['stopped' => null, 'command' => null];
    }

    /** A new draft campaign for everyone in this campaign, or only some (for example those who asked for a callback), keeping this one as the record. */
    public function followUp(Request $request, Campaign $campaign, CampaignCreator $creator)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:191'], 'result' => ['nullable', 'string']]);
        $result = $this->resultFilter($data['result'] ?? null);
        abort_if(filled($data['result'] ?? null) && ! $result, 422);

        $ids = $this->peopleWhere($campaign, $result)->pluck('contact_id')->map(fn ($id) => (int) $id)->all();
        if (! $ids) {
            return back()->with('error', 'Nobody matches that, so there is nothing to follow up.');
        }

        $made = $creator->create($request->attributes->get('team')->id, [
            'name' => $data['name'],
            'agent_id' => $campaign->agent_id,
            'brief' => $campaign->brief,
            'phone_number_id' => $campaign->phone_number_id,
            'timezone' => $campaign->timezone,
            'calling_hours_start' => substr((string) $campaign->calling_hours_start, 0, 5),
            'calling_hours_end' => substr((string) $campaign->calling_hours_end, 0, 5),
            'calling_days' => $campaign->calling_days,
            'contact_ids' => $ids,
        ]);

        return to_route('calling.campaigns.show', $made['campaign'])->with('success', "Draft ready with {$made['added']} ".($made['added'] === 1 ? 'person' : 'people').($made['skipped'] ? " ({$made['skipped']} left out: do not call or opted out)" : '').'. Check it, then press Start.');
    }

    /** Keeps the chosen people as a contact list, so they can be picked again for any campaign. */
    public function saveAsList(Request $request, Campaign $campaign)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->where('team_id', $request->attributes->get('team')->id)],
            'result' => ['required', 'string'],
        ]);
        abort_unless($this->resultFilter($data['result']), 422);

        $ids = $this->peopleWhere($campaign, $data['result'])->pluck('contact_id')->map(fn ($id) => (int) $id)->all();
        if (! $ids) {
            return back()->with('error', 'Nobody matches that, so there is nothing to save.');
        }

        $list = ContactList::create(['name' => trim($data['name'])]);
        $list->attachContacts($ids);

        return back()->with('success', 'Saved '.count($ids)." people as the list \"{$list->name}\".");
    }

    /** @return ?string a known filter key, or null for everyone */
    private function resultFilter(mixed $value): ?string
    {
        return is_string($value) && (in_array($value, ['unfinished', 'calling', 'waiting', 'retrying', 'done', 'gave_up'], true) || CallOutcome::tryFrom($value)) ? $value : null;
    }

    private function search(Request $request): ?string
    {
        $value = $request->query('q');

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 80) : null;
    }

    private function peopleWhere(Campaign $campaign, ?string $result, ?string $search = null)
    {
        return $campaign->campaignContacts()->when($search, fn ($q) => $q->whereHas('contact', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('phone_e164', 'like', "%{$search}%"))))->when($result, fn ($q) => match ($result) {
            'unfinished' => $q->whereIn('status', ['pending', 'queued', 'calling']),
            'calling' => $q->whereIn('status', ['queued', 'calling']),
            'waiting' => $q->where('status', 'pending')->where('attempts', 0),
            'retrying' => $q->where('status', 'pending')->where('attempts', '>', 0),
            'done' => $q->where('status', 'completed'),
            'gave_up' => $q->whereIn('status', ['exhausted', 'skipped']),
            default => $q->where('last_outcome', $result),
        });
    }

    /** @return array<string, int> how many people are behind each filter, only those with anyone */
    private function resultCounts(Campaign $campaign): array
    {
        $counts = $campaign->campaignContacts()->whereNotNull('last_outcome')->selectRaw('last_outcome, count(*) as n')->groupBy('last_outcome')->pluck('n', 'last_outcome')->all();
        foreach (['unfinished', 'calling', 'waiting', 'retrying', 'done', 'gave_up'] as $group) {
            $counts[$group] = $this->peopleWhere($campaign, $group)->count();
        }

        return array_filter($counts);
    }

    /** One page of lists for the campaign picker, so a long list of lists never loads at once. */
    public function lists(Request $request): JsonResponse
    {
        $page = ContactList::query()->withCount('contacts')
            ->when($request->query('q'), fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('name')->paginate(8, ['id', 'name']);

        return response()->json(['data' => $page->items(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]);
    }

    /** A short, searchable set of people for picking one by one. */
    public function people(Request $request): JsonResponse
    {
        $people = Contact::query()
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone_e164', 'like', "%{$s}%")))
            ->latest('id')->limit(20)->get(['id', 'name', 'phone_e164']);

        return response()->json(['data' => $people]);
    }

    /** How many people the chosen lists and contacts would call, and how many are left out. */
    public function audience(Request $request, CampaignAudience $audience, Spending $spending): JsonResponse
    {
        $data = $request->validate([
            'contact_list_ids' => ['sometimes', 'array', 'max:100'], 'contact_list_ids.*' => ['integer'],
            'contact_ids' => ['sometimes', 'array', 'max:1000'], 'contact_ids.*' => ['integer'],
            'skip_other_campaigns' => ['sometimes', 'boolean'],
        ]);
        $people = $audience->resolve(array_map('intval', $data['contact_list_ids'] ?? []), array_map('intval', $data['contact_ids'] ?? []), false, (bool) ($data['skip_other_campaigns'] ?? false));

        return response()->json(['will_call' => count($people['ids']), 'skipped' => $people['skipped'], 'elsewhere' => $people['elsewhere']] + $this->cost($request, $spending, count($people['ids'])));
    }

    public function addContacts(Request $request, Campaign $campaign)
    {
        $ids = Contact::query()->whereIn('id', (array) $request->input('contact_ids', []))->pluck('id')->all();
        $campaign->attachContacts($ids);

        return back()->with('success', count($ids).' contacts added.');
    }

    public function start(Request $request, Campaign $campaign)
    {
        if (! $campaign->campaignContacts()->exists()) {
            return back()->with('error', 'Add contacts before starting.');
        }
        // A draft from the phone app is kept with a stand-in agent until someone chooses.
        if ($campaign->setup && ! ($campaign->setup['agentId'] ?? null)) {
            return back()->with('error', 'Choose who will make the calls first: press Edit on this campaign.');
        }
        $starting = ['status' => 'running'];
        if ($campaign->status === 'draft') {
            // Kept with the campaign: who said these people agreed, and when.
            $request->validate(['agreed' => ['required', 'accepted']], ['agreed.*' => 'Confirm that everyone in this campaign agreed to be called.']);
            $starting += ['consent_confirmed_by' => $request->user()->id, 'consent_confirmed_at' => now()];
        }
        $campaign->update($starting);

        return back()->with('success', 'Campaign running. Calls follow your calling hours and limits.');
    }

    public function pause(Campaign $campaign)
    {
        $campaign->update(['status' => 'paused']);

        return back()->with('success', 'Campaign paused.');
    }
}
