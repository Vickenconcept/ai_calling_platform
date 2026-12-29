<?php

namespace Tests\Feature\Calling;

use App\Calling\Billing\Credits;
use App\Calling\Calls\TestCallService;
use App\Calling\Campaigns\CampaignScheduler;
use App\Calling\Numbers\CallingNumbers;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\PhoneNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SharedNumbersTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'fake',
            'calling.default_telephony_provider' => 'fake',
            'app.admin_email' => 'boss@example.com',
        ]);
        Queue::fake();
    }

    public function test_a_new_workspace_calls_from_the_shared_number_until_it_has_its_own(): void
    {
        [, $platform] = $this->tenant();
        [, $customer] = $this->tenant();
        $shared = $this->number($platform, ['shared' => true]);
        $numbers = app(CallingNumbers::class);

        $this->assertSame([$shared->id], $numbers->available($customer->id)->pluck('id')->all());

        $own = $this->number($customer, ['e164' => '+2348000000099']);

        $this->assertSame([$own->id], $numbers->available($customer->id)->pluck('id')->all());
    }

    public function test_a_test_call_and_a_campaign_go_out_from_the_shared_number_without_any_setup(): void
    {
        [, $platform] = $this->tenant();
        [, $customer] = $this->tenant();
        $this->grantCredit($customer);
        $shared = $this->number($platform, ['shared' => true]);
        $agent = $this->agent($customer);
        CallingSetting::forTeam($customer->id)->forceFill(['test_number' => '+2348022222222', 'test_number_confirmed_at' => now()])->save();

        $call = app(TestCallService::class)->start($customer->id, $agent);

        $this->assertSame($shared->e164, $call->from_number);

        $this->travelTo('2026-12-16 11:00:00 Africa/Lagos');
        $campaign = $this->campaign($customer, $agent, $shared, ['phone_number_id' => null]);
        $this->enroll($campaign, $this->contact($customer));
        $this->grantCredit($customer);

        app(CampaignScheduler::class)->dispatchForCampaign($campaign);

        $placed = Call::withoutGlobalScopes()->where('campaign_id', $campaign->id)->sole();
        $this->assertSame([$shared->e164, $customer->id], [$placed->from_number, $placed->team_id]);
    }

    public function test_private_numbers_are_off_until_the_admin_switches_them_on(): void
    {
        [$user, $team] = $this->tenant();
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $buy = fn () => $this->actingAs($user)->post("/{$team->slug}/calling/numbers/purchase", [
            'e164' => '+2348000000001', 'telephony_provider' => 'fake', 'confirm_purchase' => true,
        ]);

        $buy()->assertForbidden();
        $this->actingAs($user)->post("/{$team->slug}/calling/numbers/request-own")->assertSessionHasErrors(['country', 'business', 'reason']);
        $this->actingAs($user)->post("/{$team->slug}/calling/numbers/request-own", ['country' => 'NG', 'business' => 'Chidi Homes', 'reason' => 'Sales'])->assertSessionHas('success');
        $this->assertNotNull($team->refresh()->own_numbers_requested_at);
        $this->assertSame('Chidi Homes', $team->own_number_request['business']);

        $this->actingAs($admin)->put("/admin/workspaces/{$team->id}/own-numbers", ['enabled' => true])->assertRedirect();

        $this->assertTrue($team->refresh()->own_numbers_enabled);
        $this->assertNull($team->own_numbers_requested_at);
        $buy()->assertRedirect();
    }

    public function test_the_admin_shares_only_platform_numbers_and_customers_cannot_remove_them(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [$user, $team] = $this->tenant();
        $mine = $this->number($admin->currentTeam);
        $theirs = $this->number($team, ['e164' => '+2348000000099']);

        $this->actingAs($user)->put("/admin/numbers/{$mine->id}", ['shared' => true])->assertNotFound();
        $this->actingAs($admin)->put("/admin/numbers/{$theirs->id}", ['shared' => true])->assertNotFound();
        $this->actingAs($admin)->put("/admin/numbers/{$mine->id}", ['shared' => true])->assertRedirect();
        $this->assertTrue($mine->refresh()->shared);

        $this->actingAs($user)->delete("/{$team->slug}/calling/numbers/{$mine->id}")->assertNotFound();
        $this->assertNotNull(PhoneNumber::withoutGlobalScopes()->find($mine->id));
    }

    public function test_the_admin_switches_turn_sharing_off_and_open_buying_to_everyone(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [$user, $team] = $this->tenant();
        $this->number($admin->currentTeam, ['shared' => true]);

        $this->actingAs($admin)->put('/admin/numbers/settings', ['shared_numbers' => false, 'own_numbers_for_all' => true])->assertRedirect();

        $this->assertCount(0, app(CallingNumbers::class)->available($team->id));
        $this->actingAs($user)->get("/{$team->slug}/calling/numbers")
            ->assertInertia(fn ($page) => $page->where('canGetOwn', true)->where('usesPlatformNumbers', false));
    }

    public function test_the_admin_can_remove_a_platform_number(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $number = $this->number($admin->currentTeam, ['shared' => true]);

        $this->actingAs($admin)->delete("/admin/numbers/{$number->id}")->assertRedirect();

        $this->assertModelMissing($number);
    }

    public function test_the_admin_buys_a_number_without_credit_and_is_not_billed(): void
    {
        config(['calling.billing.allow_negative_balance' => false, 'calling.numbers.allow_purchase' => true]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $slug = $admin->currentTeam->slug;

        $this->actingAs($admin)->post("/{$slug}/calling/numbers/search", ['country' => 'NG', 'telephony_provider' => 'fake']);
        $this->actingAs($admin)->post("/{$slug}/calling/numbers/purchase", [
            'e164' => '+234801000001', 'telephony_provider' => 'fake', 'confirm_purchase' => true, 'share' => true,
        ])->assertSessionHas('success');

        $this->assertTrue(PhoneNumber::withoutGlobalScopes()->sole()->shared);
        $this->assertSame(0, app(Credits::class)->balanceCents($admin->currentTeam->id));
    }

    public function test_the_dashboard_charts_calls_and_lists_the_latest(): void
    {
        [$user, $team] = $this->tenant();
        $this->travelTo('2026-12-16 12:00:00');
        Call::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'agent_id' => $this->agent($team)->id, 'idempotency_key' => 'k1', 'telephony_provider' => 'fake',
            'from_number' => '+2348000000001', 'to_number' => '+2348022222222', 'status' => 'completed', 'outcome' => 'interested',
        ]);

        $this->actingAs($user)->get("/{$team->slug}/dashboard")->assertInertia(fn ($page) => $page
            ->has('chart.days', 30)
            ->where('chart.calls.29', 1)
            ->where('chart.interested.29', 1)
            ->where('activity.0.result', 'interested'));
    }

    public function test_one_contact_can_be_added_by_hand(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts", ['name' => 'Ngozi "N" Eze, Lagos', 'phone' => '+2348022222222', 'consent' => true, 'new_list' => 'Friends'])
            ->assertSessionHas('success');
        $this->actingAs($user)->post("/{$team->slug}/calling/contacts", ['phone' => 'abc', 'new_list' => 'Friends'])->assertSessionHasErrors('phone');

        $contact = Contact::withoutGlobalScopes()->sole();
        $this->assertSame(['Ngozi "N" Eze, Lagos', '+2348022222222', 'granted'], [$contact->name, $contact->phone_e164, $contact->consent_status]);
    }

    public function test_numbers_stay_out_of_sight_until_the_account_may_have_its_own(): void
    {
        [$user, $team] = $this->tenant();
        $see = fn (bool $expected) => $this->actingAs($user->fresh())->get("/{$team->slug}/dashboard")
            ->assertInertia(fn ($page) => $page->where('auth.ownNumbers', $expected));

        $see(false);
        $team->forceFill(['own_numbers_enabled' => true])->save();
        $see(true);
    }
}
