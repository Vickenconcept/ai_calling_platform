<?php

namespace Tests\Feature\Calling;

use App\Calling\Calls\CallPlacer;
use App\Calling\Calls\TestCallService;
use App\Calling\Campaigns\CampaignScheduler;
use App\Calling\Inbound\InboundRouter;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\NumberProvisioner;
use App\Jobs\DispatchDueCampaignsJob;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/** What changes, and what must not, when a workspace gets a number of its own. */
class OwnNumberSwitchTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private $user;

    private $team;

    private PhoneNumber $american;

    private PhoneNumber $nigerian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        config(['inertia.ssr.enabled' => false, 'calling.default_voice_provider' => 'fake']);
        $this->travelTo('2026-12-16 15:00:00'); // 16:00 in Lagos, 10:00 in New York
        [, $platform] = $this->tenant();
        $this->american = $this->number($platform, ['shared' => true, 'e164' => '+12012579376', 'telephony_provider' => 'signalwire', 'country' => 'US', 'voice_provider' => 'fake']);
        $this->nigerian = $this->number($platform, ['shared' => true, 'e164' => '+2347080629725', 'telephony_provider' => 'africastalking', 'country' => 'NG', 'voice_provider' => 'fake']);
        [$this->user, $this->team] = $this->tenant();
        $this->grantCredit($this->team);
    }

    public function test_a_running_campaign_moves_to_the_new_number_and_still_reaches_countries_it_cannot_call(): void
    {
        // Made while the workspace had only the shared lines, and tied to one of them.
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->american);
        $own = $this->number($this->team, ['e164' => '+13105550100', 'telephony_provider' => 'signalwire', 'country' => 'US', 'voice_provider' => 'fake']);
        $this->enroll($campaign, $this->contact($this->team, ['phone_e164' => '+12125550123']));
        $this->enroll($campaign, $this->contact($this->team, ['phone_e164' => '+2348022222222']));

        app(CampaignScheduler::class)->dispatchDue();

        $this->assertSame(
            ['+12125550123' => $own->e164, '+2348022222222' => $this->nigerian->e164],
            Call::withoutGlobalScopes()->orderBy('id')->pluck('from_number', 'to_number')->all(),
        );
    }

    public function test_test_calls_use_the_own_number_and_fall_back_to_a_shared_line(): void
    {
        $agent = $this->agent($this->team);
        $own = $this->number($this->team, ['e164' => '+13105550100', 'telephony_provider' => 'signalwire', 'voice_provider' => 'fake']);
        $settings = CallingSetting::forTeam($this->team->id);

        $settings->forceFill(['test_number' => '+12125550123', 'test_number_confirmed_at' => now()])->save();
        $this->assertSame($own->e164, app(TestCallService::class)->start($this->team->id, $agent)->from_number);

        $settings->forceFill(['test_number' => '+2348022222222'])->save();
        $this->assertSame($this->nigerian->e164, app(TestCallService::class)->start($this->team->id, $agent)->from_number);
    }

    public function test_the_only_agent_answers_a_new_number_and_with_several_people_ringing_back_reach_the_one_who_called(): void
    {
        $agent = $this->agent($this->team);
        $first = $this->number($this->team, ['e164' => '+13105550100', 'source' => 'byo', 'status' => 'connecting', 'provider_number_id' => 'a']);
        app(NumberProvisioner::class)->connect($first);
        $this->assertSame($agent->id, $first->refresh()->inbound_agent_id);

        $second = $this->agent($this->team, ['name' => 'Bola', 'provider_agent_id' => 'fake-agent-2']);
        $number = $this->number($this->team, ['e164' => '+13105550101', 'source' => 'byo', 'status' => 'connecting', 'provider_number_id' => 'b']);
        app(NumberProvisioner::class)->connect($number);
        $this->assertNull($number->refresh()->inbound_agent_id);

        Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'agent_id' => $second->id, 'from_number' => $number->e164, 'to_number' => '+12125550123', 'idempotency_key' => 'out', 'status' => 'completed', 'direction' => 'outbound']);

        $this->assertSame($second->id, app(InboundRouter::class)->route($number->e164, '+12125550123')?->agent?->id);
        $this->assertNull(app(InboundRouter::class)->route($number->e164, '+12125559999'));
    }

    public function test_a_suspended_customer_or_deleted_workspace_calls_nobody(): void
    {
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->american);
        $this->enroll($campaign, $this->contact($this->team));
        app(CampaignScheduler::class)->dispatchDue();
        $waiting = Call::withoutGlobalScopes()->sole();
        $this->enroll($campaign, $this->contact($this->team));

        $this->user->forceFill(['suspended_at' => now()])->save();
        $this->assertSame(0, app(CampaignScheduler::class)->dispatchDue()['queued']);
        $this->assertFalse(app(CallPlacer::class)->place($waiting));
        $this->assertSame('account_stopped', $waiting->refresh()->error);

        $this->user->forceFill(['suspended_at' => null])->save();
        $this->team->delete();
        $this->assertSame(0, app(CampaignScheduler::class)->dispatchDue()['queued']);
    }

    public function test_a_paid_number_must_be_given_back_before_the_workspace_or_account_goes(): void
    {
        $number = $this->number($this->team, ['source' => 'managed', 'e164' => '+13105550100']);

        $this->actingAs($this->user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertNotNull($this->user->fresh());

        $number->delete();
        $this->actingAs($this->user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($this->team);
    }

    public function test_an_agent_in_a_running_campaign_is_not_deleted(): void
    {
        $agent = $this->agent($this->team);
        $campaign = $this->campaign($this->team, $agent, $this->american);

        $this->actingAs($this->user)->delete("/{$this->team->slug}/calling/agents/{$agent->id}")->assertSessionHas('error');
        $this->assertNotNull(Campaign::withoutGlobalScopes()->find($campaign->id));

        $campaign->update(['status' => 'paused']);
        $this->actingAs($this->user)->delete("/{$this->team->slug}/calling/agents/{$agent->id}");
        $this->assertNull(Agent::withoutGlobalScopes()->find($agent->id));
    }

    public function test_a_waiting_campaign_says_why_and_no_page_names_a_shared_number(): void
    {
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->american);
        $this->enroll($campaign, $this->contact($this->team));
        $page = fn () => $this->actingAs($this->user)->get("/{$this->team->slug}/calling/campaigns/{$campaign->id}")->assertOk();
        $this->assertStringContainsString('held up on our side', $page()->inertiaProps('hold.text'));
        $this->assertSame(['stopped' => null, 'command' => null], $page()->inertiaProps('stalled'));

        Cache::put(DispatchDueCampaignsJob::LAST_RUN, now()->toIso8601String());
        $this->assertNull($page()->inertiaProps('hold'));
        $this->assertNull($page()->inertiaProps('stalled'));

        $campaign->update(['max_concurrent' => 1]);
        $busy = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'agent_id' => $campaign->agent_id, 'campaign_id' => $campaign->id, 'idempotency_key' => 'busy', 'to_number' => '+2348030000001', 'status' => 'in_progress']);
        $this->assertStringContainsString('using the line', $page()->inertiaProps('hold.text'));
        $busy->delete();

        $this->travelTo('2026-12-16 21:00:00');
        $this->assertStringContainsString('outside your calling hours', $page()->inertiaProps('hold.text'));

        $this->grantCredit($this->team, -10000);
        $this->assertSame('/calling/billing', $page()->inertiaProps('hold.link'));

        $this->actingAs($this->user)->get("/{$this->team->slug}/dashboard")->assertDontSee('12012579376')->assertInertia(fn ($p) => $p->where('onSharedLine', true));
        $this->assertCount(2, app(CallingNumbers::class)->lines($this->team->id));
    }
}
