<?php

namespace Tests\Feature\Calling;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Billing\Subscriptions;
use App\Calling\Campaigns\CampaignLimits;
use App\Calling\Numbers\OwnNumberAccess;
use App\Calling\Payments\PlanRenewals;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\UsageEntry;
use App\Models\User;
use App\Notifications\PlanNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private const CARD = ['token' => 'AUTH_x', 'email' => 'payer@example.com', 'last4' => '4081', 'brand' => 'visa'];

    private User $user;

    private Team $team;

    private Plan $starter;

    private Plan $growth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Notification::fake();
        Carbon::setTestNow('2026-03-10 09:00:00');
        config([
            'inertia.ssr.enabled' => false, 'app.admin_email' => 'boss@example.com', 'calling.payments.paystack.secret_key' => 'sk_test_x', 'calling.payments.paystack.currency' => 'NGN',
            'calling.payments.per_usd.NGN' => 1500, 'calling.billing.price_cents_per_minute' => 15, 'calling.billing.allow_negative_balance' => false,
        ]);
        [$this->user, $this->team] = $this->tenant();
        $this->starter = Plan::factory()->create(['name' => 'Starter', 'price_cents' => 2000, 'credit_cents' => 1500]);
        $this->growth = Plan::factory()->create(['name' => 'Growth', 'price_cents' => 5000, 'credit_cents' => 4500]);
    }

    /** Paystack answering that the latest payment was made, or not. */
    private function paystack(string $status = 'success', bool $reusable = true): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]),
            'api.paystack.co/transaction/charge_authorization' => Http::response(['data' => ['status' => $status]]),
            'api.paystack.co/transaction/verify/*' => fn () => Http::response(['data' => [
                'status' => $status, 'amount' => Payment::withoutGlobalScopes()->latest('id')->value('charge_minor'), 'currency' => 'NGN',
                'customer' => ['email' => self::CARD['email']],
                'authorization' => ['authorization_code' => 'AUTH_x', 'last4' => '4081', 'brand' => 'visa', 'reusable' => $reusable],
            ]]),
        ]);
    }

    private function choose(Plan $plan)
    {
        return $this->actingAs($this->user)->post("/{$this->team->slug}/calling/billing/plan", ['plan_id' => $plan->id, 'gateway' => 'paystack']);
    }

    private function comeBack(): void
    {
        $reference = Payment::withoutGlobalScopes()->latest('id')->value('reference');
        $this->actingAs($this->user)->get("/{$this->team->slug}/calling/billing/return?reference={$reference}")->assertSessionHas('success');
    }

    private function onPlan(Plan $plan, ?array $card = self::CARD): Subscription
    {
        return app(Subscriptions::class)->begin($this->team->id, $plan, $plan->price_cents, $plan->credit_cents, $card, 'paystack');
    }

    private function spend(int $cents, string $type = 'call_minutes'): void
    {
        UsageEntry::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'type' => $type, 'quantity' => 1, 'amount_cents' => -$cents]);
    }

    private function balance(): int
    {
        return app(Credits::class)->balanceCents($this->team->id);
    }

    private function subscription(): ?Subscription
    {
        return Subscription::withoutGlobalScopes()->where('team_id', $this->team->id)->first();
    }

    private function charges(): int
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), 'charge_authorization'))->count();
    }

    public function test_paying_for_a_plan_starts_it_once_with_its_credit_and_keeps_the_card_encrypted(): void
    {
        $this->paystack();

        $this->choose($this->starter)->assertRedirect('https://checkout.paystack.com/abc');
        Http::assertSent(fn ($request) => $request['amount'] === 3_000_000);
        $this->assertNull($this->subscription());

        $this->comeBack();
        $this->comeBack();

        $this->assertSame(1500, $this->balance());
        $this->assertSame('2026-04-10', $this->subscription()->current_period_end->toDateString());
        $this->assertSame(self::CARD, $this->subscription()->card);
        $this->assertStringNotContainsString('AUTH_x', $this->subscription()->getRawOriginal('card'));
        $this->actingAs($this->user)->get("/{$this->team->slug}/calling/billing")->assertDontSee('AUTH_x')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.card.last4', '4081')->where('needsPlan', false));
    }

    public function test_extra_credit_needs_a_plan_only_while_plans_are_on_offer(): void
    {
        $this->paystack();
        $topUp = fn () => $this->actingAs($this->user)->post("/{$this->team->slug}/calling/billing/pay", ['amount' => 10, 'gateway' => 'paystack']);

        $topUp()->assertSessionHasErrors('amount');

        $this->onPlan($this->starter);
        $topUp()->assertRedirect('https://checkout.paystack.com/abc');

        app(Subscriptions::class)->end($this->subscription());
        Plan::query()->update(['is_active' => false]);
        $topUp()->assertRedirect('https://checkout.paystack.com/abc');
    }

    public function test_a_card_renews_the_plan_and_only_the_plans_own_unused_credit_goes(): void
    {
        $this->paystack();
        $this->onPlan($this->starter);
        app(Credits::class)->grant($this->team->id, 700, 'Extra');
        $this->travel(5)->days();
        $this->spend(500);

        Carbon::setTestNow('2026-04-10 09:30:00');
        app(PlanRenewals::class)->run();
        app(PlanRenewals::class)->run();

        $this->assertSame(1, $this->charges());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'charge_authorization')
            && $request['email'] === self::CARD['email'] && $request['authorization_code'] === 'AUTH_x' && $request['amount'] === 3_000_000);
        $this->assertSame(700 + 1500, $this->balance());
        $this->assertSame('2026-05-10', $this->subscription()->current_period_end->toDateString());
    }

    public function test_a_plan_that_keeps_credit_carries_it_over(): void
    {
        $this->paystack();
        $this->starter->update(['rollover' => true]);
        $this->onPlan($this->starter);

        Carbon::setTestNow('2026-04-10 09:30:00');
        app(PlanRenewals::class)->run();

        $this->assertSame(3000, $this->balance());
    }

    public function test_spending_more_than_the_plan_leaves_extra_credit_alone(): void
    {
        $subscription = $this->onPlan($this->starter);
        app(Credits::class)->grant($this->team->id, 1000, 'Extra');
        $this->spend(1800);

        app(Subscriptions::class)->end($subscription);

        $this->assertSame(700, $this->balance());
    }

    public function test_a_refused_card_is_tried_once_a_day_and_the_plan_ends_after_the_grace(): void
    {
        $this->paystack('failed');
        $this->onPlan($this->starter);

        Carbon::setTestNow('2026-04-10 09:30:00');
        app(PlanRenewals::class)->run();
        $this->travel(1)->hours();
        app(PlanRenewals::class)->run();

        $this->assertSame(1, $this->charges());
        $this->assertSame('past_due', $this->subscription()->status);
        $this->assertNotNull(app(Plans::class)->current($this->team->id));
        Notification::assertSentToTimes($this->user, PlanNotice::class, 1);

        Carbon::setTestNow('2026-04-11 09:30:00');
        app(PlanRenewals::class)->run();
        $this->assertSame(2, $this->charges());

        Carbon::setTestNow('2026-04-13 09:30:00');
        app(PlanRenewals::class)->run();
        $this->assertSame('ended', $this->subscription()->status);
        $this->assertNull($this->subscription()->card);
        $this->assertSame(0, $this->balance());
    }

    public function test_a_card_is_never_charged_again_while_the_last_try_is_unclear(): void
    {
        $this->onPlan($this->starter);
        Carbon::setTestNow('2026-04-10 09:30:00');
        Http::swap(new Factory);
        Http::fake(['api.paystack.co/transaction/charge_authorization' => Http::response([], 200), 'api.paystack.co/transaction/verify/*' => Http::response([], 500)]);
        app(PlanRenewals::class)->run();
        $this->travel(2)->days();
        app(PlanRenewals::class)->run();

        $this->assertSame(1, $this->charges());
        $this->assertSame('active', $this->subscription()->status);

        // The money had arrived after all.
        $this->paystack();
        app(PlanRenewals::class)->run();
        $this->assertSame(0, $this->charges());
        $this->assertSame('2026-05-10', $this->subscription()->current_period_end->toDateString());
    }

    public function test_someone_who_paid_by_transfer_is_reminded_and_can_pay_again_by_hand(): void
    {
        $this->paystack(reusable: false);
        $this->choose($this->starter);
        $this->comeBack();
        $this->assertNull($this->subscription()->card);

        Carbon::setTestNow('2026-04-08 09:00:00');
        app(PlanRenewals::class)->run();
        app(PlanRenewals::class)->run();
        Notification::assertSentToTimes($this->user, PlanNotice::class, 1);
        Notification::assertSentTo($this->user, PlanNotice::class, fn (PlanNotice $notice) => $notice->what === 'pay_soon');

        $this->choose($this->starter)->assertRedirect('https://checkout.paystack.com/abc');
        $this->comeBack();
        $this->assertSame('2026-05-10', $this->subscription()->current_period_end->toDateString());
        $this->assertSame(3000, $this->balance());
    }

    public function test_a_dearer_plan_starts_now_and_a_cheaper_one_waits_for_the_month_to_end(): void
    {
        $this->paystack();
        $this->onPlan($this->starter);
        $this->travel(9)->days();

        $this->choose($this->growth)->assertRedirect('https://checkout.paystack.com/abc');
        $this->comeBack();
        $this->assertSame($this->growth->id, $this->subscription()->plan_id);
        $this->assertSame('2026-04-19', $this->subscription()->current_period_end->toDateString());
        $this->assertSame(1500 + 4500, $this->balance());

        $this->choose($this->starter)->assertSessionHas('success');
        $this->assertSame($this->growth->id, $this->subscription()->plan_id);

        Carbon::setTestNow('2026-04-19 10:00:00');
        app(PlanRenewals::class)->run();
        $this->assertSame($this->starter->id, $this->subscription()->plan_id);
        $this->assertSame(2000, Payment::withoutGlobalScopes()->latest('id')->value('amount_cents'));
    }

    public function test_a_stopped_plan_works_to_the_end_of_the_month_and_is_not_charged(): void
    {
        $this->paystack();
        $this->onPlan($this->starter);

        $this->actingAs($this->user)->delete("/{$this->team->slug}/calling/billing/plan")->assertSessionHas('success');
        app(PlanRenewals::class)->run();
        $this->assertTrue($this->subscription()->isCurrent());

        Carbon::setTestNow('2026-04-10 09:30:00');
        app(PlanRenewals::class)->run();
        $this->assertSame('ended', $this->subscription()->status);
        $this->assertSame(0, $this->charges());
    }

    public function test_a_suspended_customer_is_not_charged(): void
    {
        $this->paystack();
        $this->onPlan($this->starter);
        $this->user->forceFill(['suspended_at' => now()])->save();

        Carbon::setTestNow('2026-04-10 09:30:00');
        app(PlanRenewals::class)->run();

        $this->assertSame(0, $this->charges());
    }

    public function test_only_the_owner_or_an_admin_decides_the_plan(): void
    {
        $this->onPlan($this->starter);
        $member = User::factory()->create();
        $this->team->members()->attach($member, ['role' => 'member']);

        $this->actingAs($member)->delete("/{$this->team->slug}/calling/billing/plan")->assertForbidden();
        $this->actingAs($member)->post("/{$this->team->slug}/calling/billing/plan", ['plan_id' => $this->growth->id])->assertForbidden();
    }

    public function test_the_plan_sets_the_price_limits_agents_and_own_number(): void
    {
        config(['calling.numbers.own_for_all' => false]);
        $this->starter->update(['price_cents_per_minute' => 12, 'max_concurrent' => 4, 'daily_call_limit' => 77, 'max_agents' => 1, 'own_number' => true]);
        $this->agent($this->team);
        $limits = fn () => app(CampaignLimits::class)->forTeam($this->team->id);
        $this->assertFalse(OwnNumberAccess::allowed($this->team, $this->user));

        $subscription = $this->onPlan($this->starter);

        $this->assertSame(12, app(Plans::class)->pricePerMinute($this->team->id));
        $this->assertSame([4, 77], [$limits()['max_concurrent'], $limits()['daily_call_limit']]);
        $this->assertTrue(OwnNumberAccess::allowed($this->team, $this->user));
        $this->actingAs($this->user)->post("/{$this->team->slug}/calling/agents", ['name' => 'Bola', 'business_name' => 'Acme', 'use_case' => 'lead_qualification'])->assertSessionHasErrors('name');

        app(Subscriptions::class)->end($subscription);
        $this->assertSame(15, app(Plans::class)->pricePerMinute($this->team->id));
        $this->assertNull(app(Plans::class)->agentRefusal($this->team->id));
    }

    public function test_the_admin_manages_plans_and_people_on_one_keep_what_they_agreed_to(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $data = ['name' => 'Pro', 'price_cents' => 9000, 'credit_cents' => 8000, 'rollover' => false, 'own_number' => true, 'highlighted' => true, 'is_active' => true, 'features' => ['Help on WhatsApp']];

        $this->actingAs($this->user)->post('/admin/plans', $data)->assertNotFound();
        $this->actingAs($admin)->post('/admin/plans', ['max_concurrent' => 99] + $data)->assertSessionHasErrors(['max_concurrent' => 'The calls at once field must not be greater than 5.']);
        $this->actingAs($admin)->post('/admin/plans', $data)->assertSessionHasNoErrors();
        $pro = Plan::query()->firstWhere('name', 'Pro');
        $this->actingAs($admin)->post("/admin/workspaces/{$this->team->id}/plan", ['plan_id' => $pro->id])->assertSessionHas('success');
        $this->assertSame(8000, $this->balance());

        $this->actingAs($admin)->put("/admin/plans/{$pro->id}", ['price_cents' => 12000] + $data)->assertSessionHasNoErrors();
        $this->assertSame(9000, $this->subscription()->price_cents);

        $this->actingAs($admin)->delete("/admin/plans/{$pro->id}")->assertSessionHas('error');
        $this->actingAs($admin)->delete("/admin/plans/{$this->growth->id}")->assertSessionHas('success');
        $this->actingAs($admin)->get('/admin/plans')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/Plans')->where('totals.customers', 1)->has('plans', 2));
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('plans.1.name', 'Pro')->where('plans.1.offers', fn ($offers) => $offers->contains('Help on WhatsApp')))
            ->assertSee('"price":"120.00"', false);
    }
}
