<?php

namespace Tests\Feature\Calling;

use App\Calling\Campaigns\CampaignScheduler;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\NumberRouting;
use App\Jobs\PlaceCallJob;
use App\Models\Call;
use App\Models\PhoneNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class NumberCapacityTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'fake', 'calling.default_telephony_provider' => 'fake',
            'app.admin_email' => 'boss@example.com', 'calling.numbers.capacity.default' => ['concurrent' => 2, 'gap_seconds' => 1],
        ]);
        Queue::fake();
    }

    private function busy($team, string $from, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'idempotency_key' => uniqid('busy'), 'from_number' => $from, 'to_number' => '+2348022222222', 'status' => 'in_progress']);
        }
    }

    public function test_a_full_shared_number_hands_new_calls_to_another_shared_number(): void
    {
        [, $platform] = $this->tenant();
        [, $customer] = $this->tenant();
        $first = $this->number($platform, ['shared' => true, 'e164' => '+2348000000001']);
        $second = $this->number($platform, ['shared' => true, 'e164' => '+2348000000002']);
        $numbers = app(CallingNumbers::class);

        $this->assertSame($first->id, $numbers->forCall($customer->id, $first->id, '+2348022222222')->id);

        $this->busy($platform, $first->e164, 2);

        $this->assertFalse($numbers->hasRoom($first));
        $this->assertSame($second->id, $numbers->forCall($customer->id, $first->id, '+2348022222222')->id);
    }

    public function test_with_no_number_chosen_a_call_leaves_from_a_shared_number_that_can_reach_its_country(): void
    {
        [, $platform] = $this->tenant();
        [, $customer] = $this->tenant();
        $american = $this->number($platform, ['shared' => true, 'e164' => '+12012579376', 'telephony_provider' => 'signalwire']);
        $nigerian = $this->number($platform, ['shared' => true, 'e164' => '+2347080629725', 'telephony_provider' => 'africastalking']);
        $numbers = app(CallingNumbers::class);

        $this->assertSame($nigerian->id, $numbers->forCall($customer->id, null, '+2348022222222')->id);
        $this->assertSame($american->id, $numbers->forCall($customer->id, null, '+14155550100')->id);
    }

    public function test_a_workspaces_own_number_is_never_swapped_and_its_calls_wait_when_it_is_full(): void
    {
        [, $platform] = $this->tenant();
        [, $customer] = $this->tenant();
        $this->number($platform, ['shared' => true, 'e164' => '+2348000000001']);
        $own = $this->number($customer, ['e164' => '+2348000000099']);
        $agent = $this->agent($customer);
        $this->travelTo('2026-12-16 11:00:00 Africa/Lagos');
        $campaign = $this->campaign($customer, $agent, $own);
        $this->enroll($campaign, $this->contact($customer));
        $this->grantCredit($customer);
        $this->busy($customer, $own->e164, 2);

        $stats = app(CampaignScheduler::class)->dispatchForCampaign($campaign);

        $this->assertSame([0, 1], [$stats['queued'], $stats['deferred']]);
        $this->assertSame(2, Call::withoutGlobalScopes()->where('team_id', $customer->id)->count(), 'a call was placed on a full number');
    }

    public function test_calls_from_one_number_start_a_second_apart(): void
    {
        [, $customer] = $this->tenant();
        $number = $this->number($customer, ['e164' => '+2348000000099', 'max_concurrent' => 10]);
        $agent = $this->agent($customer);
        $this->travelTo('2026-12-16 11:00:00 Africa/Lagos');
        $campaign = $this->campaign($customer, $agent, $number, ['max_concurrent' => 5, 'calls_per_minute' => 60]);
        foreach (range(1, 3) as $i) {
            $this->enroll($campaign, $this->contact($customer));
        }
        $this->grantCredit($customer);

        app(CampaignScheduler::class)->dispatchForCampaign($campaign);

        $delays = [];
        Queue::assertPushed(PlaceCallJob::class, function (PlaceCallJob $job) use (&$delays) {
            $delays[] = $job->delay?->diffInSeconds(now(), true) ?? 0;

            return true;
        });
        $this->assertCount(3, $delays);
        $this->assertSame([0, 1, 2], array_map(fn ($d) => (int) round($d), $delays));
    }

    public function test_the_admin_sets_how_many_calls_a_number_carries_and_a_provider_default_applies_otherwise(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $number = $this->number($admin->currentTeam, ['shared' => true, 'telephony_provider' => 'africastalking']);
        config(['calling.numbers.capacity.africastalking' => ['concurrent' => 40, 'gap_seconds' => 1]]);
        $numbers = app(CallingNumbers::class);

        $this->assertSame(40, $numbers->capacity($number));

        $this->actingAs($admin)->put("/admin/numbers/{$number->id}", ['max_concurrent' => 12])->assertSessionHasNoErrors();
        $this->assertSame(12, $numbers->capacity($number->refresh()));
        $this->assertTrue($number->refresh()->shared, 'saving the limit changed sharing');

        $this->actingAs($admin)->put("/admin/numbers/{$number->id}", ['max_concurrent' => null]);
        $this->assertSame(40, $numbers->capacity($number->refresh()));
    }

    public function test_the_admin_adds_a_nigerian_number_by_hand_and_it_may_call_nigeria(): void
    {
        config(['calling.providers.telephony.africastalking.options.sip_host' => 'sip.example.test']);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [, $customer] = $this->tenant();

        $this->actingAs($admin)->post('/admin/numbers/register', ['telephony_provider' => 'africastalking', 'e164' => '0708 062 9725', 'max_concurrent' => 30])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/numbers/register', ['telephony_provider' => 'africastalking', 'e164' => '+2347080629725'])->assertSessionHasErrors('e164');
        $this->actingAs($admin)->post('/admin/numbers/register', ['telephony_provider' => 'zernio', 'e164' => '+2347080629726'])->assertSessionHasErrors('telephony_provider');

        $number = PhoneNumber::withoutGlobalScopes()->where('e164', '+2347080629725')->firstOrFail();
        $this->assertTrue($number->shared);
        $this->assertSame(30, $number->max_concurrent);
        $this->assertTrue(app(NumberRouting::class)->canCall('africastalking', 'NG'));
    }

    public function test_a_workspace_asks_for_a_number_that_is_not_sold_online_and_the_admin_adds_it_for_them_alone(): void
    {
        config(['calling.providers.telephony.africastalking.options.sip_host' => 'sip.example.test', 'inertia.ssr.enabled' => false]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $this->number($admin->currentTeam, ['shared' => true, 'e164' => '+2348000000001']);
        [$user, $team] = $this->tenant();
        $ask = ['country' => 'NG', 'business' => 'Grace Church', 'reason' => 'Calling members'];

        $this->actingAs($user)->post("/{$team->slug}/calling/numbers/request-setup", $ask)->assertForbidden();
        $team->forceFill(['own_numbers_enabled' => true])->save();
        $this->actingAs($user)->post("/{$team->slug}/calling/numbers/request-setup", $ask)->assertSessionHasNoErrors();

        $this->actingAs($user)->get("/{$team->slug}/calling/numbers")->assertOk()->assertDontSee('+2348000000001')
            ->assertInertia(fn ($page) => $page->where('setupRequested', 'NG')->where('usesPlatformNumbers', true));
        $this->actingAs($user)->get("/{$team->slug}/calling/campaigns")->assertOk()->assertDontSee('+2348000000001');
        $this->actingAs($user)->get("/{$team->slug}/calling/agents")->assertOk()->assertDontSee('+2348000000001');

        $this->actingAs($admin)->post('/admin/numbers/register', ['telephony_provider' => 'africastalking', 'e164' => '+2347080629725', 'workspace' => $team->id])->assertSessionHasNoErrors();

        $number = PhoneNumber::withoutGlobalScopes()->where('e164', '+2347080629725')->sole();
        $this->assertSame([$team->id, false], [$number->team_id, $number->shared]);
        $this->assertNull($team->refresh()->own_numbers_requested_at);
        $this->actingAs($user)->get("/{$team->slug}/calling/numbers")->assertInertia(fn ($page) => $page->where('setupRequested', null)->where('numbers.0.e164', '+2347080629725'));
    }

    public function test_allowing_a_request_keeps_it_open_only_where_numbers_are_not_sold_online(): void
    {
        config([
            'calling.default_telephony_provider' => 'zernio', 'calling.numbers.main_carrier' => 'zernio',
            'calling.providers.telephony.zernio.credentials.api_key' => 'z',
        ]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        foreach (['NG' => true, 'US' => false] as $country => $staysOpen) {
            [$user, $team] = $this->tenant();
            $this->actingAs($user)->post("/{$team->slug}/calling/numbers/request-own", ['country' => $country, 'business' => 'Grace Church', 'reason' => 'Calling members'])->assertSessionHasNoErrors();
            $this->actingAs($admin)->put("/admin/workspaces/{$team->id}/own-numbers", ['enabled' => true])->assertRedirect();

            $team->refresh();
            $this->assertTrue($team->own_numbers_enabled);
            $this->assertSame($staysOpen, $team->own_numbers_requested_at !== null, $country);
        }
    }

    public function test_a_customer_cannot_add_numbers(): void
    {
        [$user] = $this->tenant();

        $this->actingAs($user)->post('/admin/numbers/register', ['telephony_provider' => 'africastalking', 'e164' => '+2347080629725'])->assertNotFound();
    }
}
