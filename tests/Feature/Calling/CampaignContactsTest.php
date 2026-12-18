<?php

namespace Tests\Feature\Calling;

use App\Models\CampaignContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CampaignContactsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_a_long_list_is_attached_in_bulk_and_asking_twice_adds_nobody_twice(): void
    {
        $this->setUpTenants();
        [, $team] = $this->tenant();
        $campaign = $this->campaign($team, $this->agent($team), $this->number($team));
        $ids = collect(range(1, 1200))->map(fn () => $this->contact($team)->id)->all();

        $campaign->attachContacts($ids);
        $campaign->attachContacts([...array_slice($ids, 0, 10), $this->contact($team)->id]);

        $this->assertSame(1201, CampaignContact::withoutGlobalScopes()->where('campaign_id', $campaign->id)->count());
        $this->assertSame(
            ['pending' => 1201],
            CampaignContact::withoutGlobalScopes()->where('campaign_id', $campaign->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
        );
    }
}
