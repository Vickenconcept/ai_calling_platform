<?php

namespace App\Calling\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Calling\Campaigns\CampaignLimits;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The app's New campaign form: what can be chosen, and how what was chosen becomes a campaign. */
class CampaignForms
{
    /** How often and how far apart people are tried is set for each account by the platform, so there is one choice. */
    private const ATTEMPTS = 'standard';

    private const GOALS = [
        'followup' => ['Follow up', 'Thank them for their interest, answer simple questions, and offer to book an appointment.'],
        'reminder' => ['Remind', 'Remind them of their appointment and ask if they can still attend. Offer to move it if not.'],
        'survey' => ['Survey', 'Ask how their last visit went, on a scale of 1 to 5, and what could be better.'],
        'winback' => ['Win back', 'Say it has been a while, share what is new, and offer to book their next visit.'],
    ];

    private const HOURS = ['09:00-17:00' => '9 AM to 5 PM', '10:00-16:00' => '10 AM to 4 PM', '12:00-19:00' => '12 PM to 7 PM'];

    public function __construct(private readonly CampaignLimits $limits) {}

    /** @return list<array{id: string, label: string, brief: string}> what a campaign can be for, each with words to start from */
    public static function goals(): array
    {
        return array_map(fn (string $id, array $goal) => ['id' => $id, 'label' => $goal[0], 'brief' => $goal[1]], array_keys(self::GOALS), self::GOALS);
    }

    /** @return array<string, mixed> */
    public function options(int $teamId): array
    {
        $limits = $this->limits->forTeam($teamId);
        [$tries, $minutes] = [$limits['max_attempts'], $limits['retry_interval_minutes']];
        $apart = $minutes % 60 ? "{$minutes} minutes" : ($minutes === 60 ? '1 hour' : intdiv($minutes, 60).' hours');

        return [
            'goals' => self::goals(),
            'agents' => Agent::query()->where('status', 'published')->orderBy('id')->get()
                ->map(fn (Agent $a) => ['id' => (string) $a->id, 'name' => $a->name, 'note' => ucfirst((string) $a->personality)])->all(),
            'hours' => array_map(fn (string $id, string $label) => ['id' => $id, 'label' => $label, 'start' => self::minutes(substr($id, 0, 5)), 'end' => self::minutes(substr($id, 6))], array_keys(self::HOURS), self::HOURS),
            'attempts' => [[
                'id' => self::ATTEMPTS,
                'label' => $tries === 1 ? 'Once' : "Up to {$tries} times, {$apart} apart",
                'count' => $tries,
                'gapHours' => $tries === 1 ? null : round($minutes / 60, 1),
            ]],
        ];
    }

    /** @return Builder<Campaign> */
    public function ready(): Builder
    {
        return Campaign::query()->with('agent:id,name,status')->withCount([
            'campaignContacts as total',
            'campaignContacts as done' => fn ($q) => $q->whereNotIn('status', ['pending', 'queued', 'calling']),
            'campaignContacts as answered' => fn ($q) => $q->whereNotNull('last_outcome')->whereNotIn('last_outcome', CallCards::UNANSWERED),
            'campaignContacts as booked' => fn ($q) => $q->where('last_outcome', 'appointment_booked'),
        ]);
    }

    /** @return array<string, mixed> */
    public function card(Campaign $campaign): array
    {
        $draft = $campaign->status === 'draft';
        $agent = $draft && $campaign->setup && ! ($campaign->setup['agentId'] ?? null) ? null : $campaign->agent;

        return [
            'id' => (string) $campaign->id,
            'name' => $campaign->name,
            'status' => $campaign->status === 'running' ? 'active' : $campaign->status,
            'agent' => $agent ? ['id' => (string) $agent->id, 'name' => $agent->name] : null,
            'done' => (int) $campaign->done,
            'total' => (int) $campaign->total,
            'note' => $draft ? 'Not started yet' : "{$campaign->answered} answered, {$campaign->booked} ".($campaign->booked === 1 ? 'appointment' : 'appointments').' booked',
            'createdAt' => Format::moment($campaign->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public function full(int $id): array
    {
        $campaign = $this->ready()->findOrFail($id);

        return $this->card($campaign) + ['setup' => $this->setup($campaign)];
    }

    /** @return array<string, mixed> what the form was left with, also for a campaign made on the web */
    public function setup(Campaign $campaign): array
    {
        $saved = (array) $campaign->setup;
        $list = $saved['listId'] ?? null;

        return [
            'goalId' => $saved['goalId'] ?? null,
            'brief' => (string) $campaign->brief,
            'name' => $campaign->name,
            'agentId' => $saved ? ($saved['agentId'] ?? null) : (string) $campaign->agent_id,
            // A list deleted since is no longer a choice.
            'listId' => $list && ContactList::query()->whereKey($list)->exists() ? (string) $list : null,
            'hoursId' => array_key_exists('hoursId', $saved) ? $saved['hoursId'] : substr((string) $campaign->calling_hours_start, 0, 5).'-'.substr((string) $campaign->calling_hours_end, 0, 5),
            'days' => $saved['days'] ?? array_map(fn ($day) => BookingCalendar::DAYS[(int) $day - 1], (array) $campaign->calling_days),
            'attemptsId' => self::ATTEMPTS,
        ];
    }

    /** @param  array<string, mixed>  $form  checked by the controller; every part may be missing */
    public function save(int $teamId, array $form, ?Campaign $campaign = null): Campaign
    {
        $setup = array_merge($campaign ? $this->setup($campaign) : ['goalId' => null, 'brief' => '', 'name' => '', 'agentId' => null, 'listId' => null, 'hoursId' => null, 'days' => [], 'attemptsId' => self::ATTEMPTS], $form);

        // A half-finished draft still needs an agent to be kept, so it borrows the first until one is chosen.
        $agent = $setup['agentId'] ? Agent::query()->find($setup['agentId']) : Agent::query()->orderByRaw("case when status = 'published' then 0 else 1 end")->orderBy('id')->first();
        $list = $setup['listId'] ? ContactList::query()->find($setup['listId']) : null;
        $wrong = array_filter([
            'setup.agentId' => ! $agent ? ($setup['agentId'] ? 'That agent is not there any more.' : 'Make an AI agent on the website first.') : null,
            'setup.listId' => $setup['listId'] && ! $list ? 'That list is not there any more.' : null,
        ]);
        if ($wrong) {
            throw ValidationException::withMessages($wrong);
        }

        [$start, $end] = explode('-', $setup['hoursId'] ?: array_key_first(self::HOURS));
        $data = [
            'name' => trim((string) $setup['name']) ?: 'Untitled campaign',
            'agent_id' => $agent->id,
            'brief' => trim((string) $setup['brief']) ?: null,
            'timezone' => CallingSetting::forTeam($teamId)->localTimezone(),
            'calling_hours_start' => $start,
            'calling_hours_end' => $end,
            'calling_days' => array_map(fn (string $day) => array_search($day, BookingCalendar::DAYS, true) + 1, $setup['days'] ?: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri']),
            'setup' => array_intersect_key($setup, array_flip(['goalId', 'agentId', 'listId', 'hoursId', 'days'])),
        ];

        return DB::transaction(function () use ($teamId, $campaign, $data, $list, $form) {
            $campaign ??= new Campaign(['status' => 'draft'] + $this->limits->forTeam($teamId));
            $campaign->fill($data)->save();
            if (array_key_exists('listId', $form)) {
                $this->people($campaign, $list?->id);
            }

            return $campaign;
        });
    }

    /** Puts exactly the callable people of one list in a draft. Also done at launch, as lists change. */
    public function people(Campaign $campaign, ?int $listId): void
    {
        $campaign->campaignContacts()->delete();
        $campaign->attachContacts($listId ? $this->callable($listId)->pluck('contacts.id')->map(fn ($id) => (int) $id)->all() : []);
    }

    /** @return Builder<Contact> everyone on a list who may be called */
    public function callable(int $listId): Builder
    {
        return Contact::query()->callable()->whereHas('lists', fn ($q) => $q->whereKey($listId));
    }

    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);
    }
}
