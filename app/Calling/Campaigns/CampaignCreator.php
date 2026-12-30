<?php

namespace App\Calling\Campaigns;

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
        // Both ids must belong to this tenant: the scoped queries 404 otherwise.
        Agent::query()->findOrFail($data['agent_id']);
        if ($data['phone_number_id'] ?? null) {
            abort_unless($this->numbers->available($teamId)->contains('id', (int) $data['phone_number_id']), 404);
        }

        $people = $this->audience->resolve(
            array_map('intval', $data['contact_list_ids'] ?? []),
            array_map('intval', $data['contact_ids'] ?? []),
            (bool) ($data['all_contacts'] ?? false),
            (bool) ($data['skip_other_campaigns'] ?? false),
        );
        $campaign = Campaign::create([
            ...collect($data)->except(['all_contacts', 'contact_list_ids', 'contact_ids', 'skip_other_campaigns'])->all(),
            ...$this->limits->forTeam($teamId),
        ]);

        $campaign->attachContacts($people['ids']);

        return ['campaign' => $campaign, 'added' => count($people['ids']), 'skipped' => $people['skipped'], 'elsewhere' => $people['elsewhere']];
    }
}
