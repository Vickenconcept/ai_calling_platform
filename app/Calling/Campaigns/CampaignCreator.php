<?php

namespace App\Calling\Campaigns;

use App\Calling\Appointments\BookingCalendar;
use App\Calling\Numbers\CallingNumbers;
use App\Models\Agent;
use App\Models\Campaign;

/** Makes a draft campaign for the signed-in workspace: its pace comes from the admin's limits, its people from the chosen lists. */
class CampaignCreator
{
    public function __construct(private readonly CampaignLimits $limits, private readonly CampaignAudience $audience, private readonly CallingNumbers $numbers) {}

    /**
     * @param  array<string, mixed>  $data  Validated by StoreCampaignRequest.
     * @return array{campaign: Campaign, added: int, skipped: int, elsewhere: int}
     */
    public function create(int $teamId, array $data): array
    {
        [$fields, $people] = $this->read($teamId, $data);
        $campaign = Campaign::create([...$fields, ...$this->limits->forTeam($teamId)]);
        $campaign->attachContacts($people['ids']);

        return ['campaign' => $campaign, 'added' => count($people['ids']), 'skipped' => $people['skipped'], 'elsewhere' => $people['elsewhere']];
    }

    /**
     * Changes a draft. People chosen here join those already in it.
     *
     * @param  array<string, mixed>  $data  Validated by StoreCampaignRequest.
     */
    public function change(Campaign $draft, array $data): void
    {
        [$fields, $people] = $this->read($draft->team_id, $data);
        if ($draft->setup) {
            // Kept in step with what the phone app shows for its own drafts.
            $fields['setup'] = array_merge($draft->setup, [
                'agentId' => (string) $data['agent_id'],
                'hoursId' => $data['calling_hours_start'].'-'.$data['calling_hours_end'],
                'days' => array_map(fn ($day) => BookingCalendar::DAYS[(int) $day - 1], $data['calling_days']),
                // The app calls only its own list when it starts, which would leave out the people added here.
            ], $people['ids'] ? ['listId' => null] : []);
        }
        $draft->update($fields);
        $draft->attachContacts($people['ids']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array{ids: list<int>, skipped: int, elsewhere: int}}
     */
    private function read(int $teamId, array $data): array
    {
        // Both ids must belong to this tenant: the scoped queries 404 otherwise.
        Agent::query()->findOrFail($data['agent_id']);
        if ($data['phone_number_id'] ?? null) {
            abort_unless($this->numbers->available($teamId)->contains('id', (int) $data['phone_number_id']), 404);
        }

        return [
            collect($data)->except(['all_contacts', 'contact_list_ids', 'contact_ids', 'skip_other_campaigns'])->all(),
            $this->audience->resolve(
                array_map('intval', $data['contact_list_ids'] ?? []),
                array_map('intval', $data['contact_ids'] ?? []),
                (bool) ($data['all_contacts'] ?? false),
                (bool) ($data['skip_other_campaigns'] ?? false),
            ),
        ];
    }
}
