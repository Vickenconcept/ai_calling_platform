<?php

namespace Tests\Feature\Api;

use App\Enums\TeamRole;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WorkspaceApiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'fake',
            'calling.default_telephony_provider' => 'fake',
            'calling.numbers.allow_purchase' => true,
        ]);
        Queue::fake();
    }

    private function url(User $user, string $path): string
    {
        $this->withToken(ApiToken::issue($user, 'Phone'));

        return "/api/v1/workspaces/{$user->currentTeam->slug}/{$path}";
    }

    public function test_an_agent_is_created_published_and_listed_without_service_names(): void
    {
        [$user] = $this->tenant();

        $this->postJson($this->url($user, 'agents'), ['name' => 'Ada', 'business_name' => 'Acme', 'use_case' => 'lead_qualifier'])
            ->assertCreated()->assertJsonPath('data.status', 'published')->assertJsonPath('live', true);

        $this->getJson($this->url($user, 'agents'))->assertOk()
            ->assertJsonPath('data.0.name', 'Ada')
            ->assertJsonMissingPath('data.0.voice_provider');
    }

    public function test_deleting_an_agent_that_answers_an_unconnected_number_works(): void
    {
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $this->number($team, ['inbound_agent_id' => $agent->id, 'status' => 'connecting']);

        $this->deleteJson($this->url($user, "agents/{$agent->id}"))->assertNoContent();
        $this->assertModelMissing($agent);
    }

    public function test_another_workspaces_records_cannot_be_reached(): void
    {
        [$user] = $this->tenant();
        [, $other] = $this->tenant();
        $agent = $this->agent($other);

        $this->getJson($this->url($user, "agents/{$agent->id}"))->assertNotFound();
        $this->getJson("/api/v1/workspaces/{$other->slug}/agents")->assertForbidden();
    }

    public function test_a_number_is_searched_and_bought_by_country_only(): void
    {
        [$user, $team] = $this->tenant();
        $team->forceFill(['own_numbers_enabled' => true])->save();
        $this->grantCredit($team);

        $offer = $this->postJson($this->url($user, 'numbers/search'), ['country' => 'US'])->assertOk()
            ->assertJsonMissingPath('provider')->json('offers.0.e164');

        $this->postJson($this->url($user, 'numbers/purchase'), ['country' => 'US', 'e164' => $offer])
            ->assertJsonValidationErrors('confirm_purchase');
        $this->postJson($this->url($user, 'numbers/purchase'), ['country' => 'US', 'e164' => $offer, 'confirm_purchase' => true])
            ->assertCreated()->assertJsonPath('data.e164', $offer)->assertJsonMissingPath('data.telephony_provider');
    }

    public function test_a_plain_member_cannot_buy_numbers(): void
    {
        [$owner, $team] = $this->tenant();
        $member = User::factory()->create();
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $member->switchTeam($team);

        $this->postJson($this->url($member, 'numbers/purchase'), ['country' => 'US', 'e164' => '+12025550100', 'confirm_purchase' => true])
            ->assertForbidden();
    }

    public function test_a_campaign_needs_contacts_before_it_starts(): void
    {
        [$user, $team] = $this->tenant();
        $campaign = $this->campaign($team, $this->agent($team), $this->number($team), ['status' => 'draft']);

        $this->postJson($this->url($user, "campaigns/{$campaign->id}/start"))->assertJsonValidationErrors('campaign');

        $this->enroll($campaign, $this->contact($team));
        $this->postJson($this->url($user, "campaigns/{$campaign->id}/start"))->assertOk()->assertJsonPath('data.status', 'running');
    }

    public function test_the_test_number_is_saved_and_confirmed(): void
    {
        [$user] = $this->tenant();

        $this->putJson($this->url($user, 'settings'), ['test_number' => 'abc'])->assertJsonValidationErrors('test_number');
        $this->putJson($this->url($user, 'settings'), ['test_number' => '+2348012345678', 'confirm_test_number' => true])
            ->assertOk()->assertJsonPath('test_number_confirmed', true);
        $this->getJson($this->url($user, 'dashboard'))->assertOk()->assertJsonStructure(['stats', 'setup', 'balance_cents']);
    }
}
