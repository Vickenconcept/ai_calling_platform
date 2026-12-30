<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Calling\Billing\Credits;
use App\Calling\Mobile\CampaignForms;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Calling\Mobile\Spending;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ContactList;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignController extends Controller
{
    public function __construct(private readonly CampaignForms $forms, private readonly Credits $credits, private readonly Spending $spending) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json($this->forms->options($request->attributes->get('team')->id));
    }

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $search = Format::search($request);
        $like = Format::like($search);
        $page = $this->forms->ready()
            ->when(in_array($status, ['active', 'paused', 'completed', 'draft'], true), fn ($q) => $q->where('status', $status === 'active' ? 'running' : $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($any) => $any->where('name', 'like', $like)->orWhereHas('agent', fn ($a) => $a->where('name', 'like', $like))))
            ->orderByDesc('id')->cursorPaginate(Format::limit($request));

        return response()->json(Format::page($page, $this->forms->card(...)) + ['hasDrafts' => Campaign::query()->where('status', 'draft')->exists()]);
    }

    public function show(string $campaign): JsonResponse
    {
        return response()->json($this->forms->full((int) $campaign));
    }

    public function estimate(Request $request): JsonResponse
    {
        $data = $request->validate(['listId' => ['required', 'integer'], 'attemptsId' => ['nullable', 'string']]);
        $teamId = $request->attributes->get('team')->id;
        $list = ContactList::query()->find($data['listId']) ?? throw ValidationException::withMessages(['listId' => 'That list is not there any more.']);
        $people = $this->forms->callable($list->id)->count();
        $estimate = $this->spending->estimate($teamId, $people);

        return response()->json([
            'contacts' => $people,
            'cost' => Format::money($estimate['cost']),
            'credit' => Format::money($this->spending->balance($teamId)),
            'shortfall' => $estimate['shortfall'] ? Format::money($estimate['shortfall']) : null,
            'trial' => $this->spending->trial($teamId),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $campaign = $this->forms->save($request->attributes->get('team')->id, $this->form($request));

        return response()->json($this->forms->full($campaign->id), 201);
    }

    public function update(Request $request, string $campaign): JsonResponse
    {
        $draft = Campaign::query()->findOrFail($campaign);
        if ($draft->status !== 'draft') {
            throw MobileError::state('This campaign has started, so it can\'t be changed.');
        }
        $this->forms->save($request->attributes->get('team')->id, $this->form($request), $draft);

        return response()->json($this->forms->full($draft->id));
    }

    public function launch(Request $request, string $campaign): JsonResponse
    {
        $request->validate(['consentConfirmed' => ['required', 'accepted']], ['consentConfirmed.accepted' => 'Confirm that everyone on this list agreed to be called.']);
        $draft = Campaign::query()->with('agent')->findOrFail($campaign);
        if ($draft->status !== 'draft') {
            throw MobileError::state('This campaign has already started.');
        }

        $setup = $this->forms->setup($draft);
        if ($setup['listId']) {
            $this->forms->people($draft, (int) $setup['listId']);
        }
        $missing = array_filter([
            'setup.agentId' => ! $setup['agentId'] ? 'Choose an agent.' : ($draft->agent?->status !== 'published' ? 'This agent is not live yet. Put it live on the website.' : null),
            'setup.hoursId' => ! $setup['hoursId'] ? 'Choose the calling hours.' : null,
            'setup.days' => ! $setup['days'] ? 'Choose at least one day.' : null,
            'setup.listId' => ! $draft->campaignContacts()->exists() ? ($setup['listId'] ? 'Nobody on this list can be called.' : 'Choose who to call.') : null,
        ]);
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }

        return $this->move($draft, 'draft', 'running', [
            'consent_confirmed_by' => $request->user()->id, 'consent_confirmed_at' => now(),
        ]);
    }

    public function pause(string $campaign): JsonResponse
    {
        return $this->move(Campaign::query()->findOrFail($campaign), 'running', 'paused');
    }

    public function resume(string $campaign): JsonResponse
    {
        return $this->move(Campaign::query()->findOrFail($campaign), 'paused', 'running');
    }

    /** @param  array<string, mixed>  $with */
    private function move(Campaign $campaign, string $from, string $to, array $with = []): JsonResponse
    {
        if ($campaign->status === $from && $to === 'running' && ! $this->credits->coversAnotherCall($campaign->team_id)) {
            throw new MobileError(402, 'insufficient_credit', 'You don\'t have enough call credit. Add credit on the website.');
        }
        // Changed only from the state it was seen in, so two people pressing at once cannot both do it.
        if (! Campaign::query()->whereKey($campaign->id)->where('status', $from)->update(['status' => $to] + $with)) {
            throw MobileError::state(match ($from) {
                'running' => 'This campaign isn\'t calling right now.',
                'paused' => 'This campaign isn\'t paused.',
                default => 'This campaign has already started.',
            });
        }

        return response()->json($this->forms->card($this->forms->ready()->findOrFail($campaign->id)));
    }

    /** @return array<string, mixed> only what was sent */
    private function form(Request $request): array
    {
        return $request->validate([
            'setup' => ['present', 'array'],
            'setup.goalId' => ['nullable', 'string', 'max:40'],
            'setup.brief' => ['nullable', 'string', 'max:1000'],
            'setup.name' => ['nullable', 'string', 'max:191'],
            'setup.agentId' => ['nullable', 'integer'],
            'setup.listId' => ['nullable', 'integer'],
            'setup.hoursId' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/', function (string $attribute, string $value, Closure $fail): void {
                if (substr($value, 0, 5) >= substr($value, 6)) {
                    $fail('The end must be after the start.');
                }
            }],
            'setup.days' => ['nullable', 'array', 'max:7'],
            'setup.days.*' => ['distinct', Rule::in(BookingCalendar::DAYS)],
            'setup.attemptsId' => ['nullable', 'string', 'max:20'],
        ])['setup'] ?? [];
    }
}
