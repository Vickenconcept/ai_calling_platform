<?php

namespace Tests\Feature\Calling;

use App\Calling\Billing\Credits;
use App\Models\Payment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['calling.payments.paystack.secret_key' => 'sk_test_x', 'calling.payments.per_usd.NGN' => 1500]);
        [$this->user, $this->team] = $this->tenant();
    }

    private function fakePaystack(int $amount = 1_500_000, string $status = 'success'): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]),
            'api.paystack.co/transaction/verify/*' => Http::response(['data' => ['status' => $status, 'amount' => $amount, 'currency' => 'NGN']]),
        ]);
    }

    private function payment(): Payment
    {
        return Payment::factory()->create(['team_id' => $this->team->id, 'amount_cents' => 1000, 'charge_minor' => 1_500_000]);
    }

    private function balance(): int
    {
        return app(Credits::class)->balanceCents($this->team->id);
    }

    public function test_checkout_charges_the_naira_price_and_leaves_the_balance_alone(): void
    {
        $this->fakePaystack();
        $before = $this->balance();

        $this->actingAs($this->user)->post("/{$this->team->slug}/calling/billing/pay", ['amount' => 10, 'gateway' => 'paystack'])
            ->assertRedirect('https://checkout.paystack.com/abc');

        Http::assertSent(fn ($request) => $request['amount'] === 1_500_000 && $request['currency'] === 'NGN');
        $this->assertSame($before, $this->balance());
        $this->actingAs($this->user)->post("/{$this->team->slug}/calling/billing/pay", ['amount' => 1, 'gateway' => 'paystack'])->assertSessionHasErrors('amount');
    }

    public function test_confirmed_money_is_credited_once(): void
    {
        $this->fakePaystack();
        $payment = $this->payment();
        $before = $this->balance();
        $url = "/{$this->team->slug}/calling/billing/return?reference={$payment->reference}";

        $this->actingAs($this->user)->get($url)->assertSessionHas('success');
        $this->actingAs($this->user)->get($url)->assertSessionHas('success');

        $this->assertSame($before + 1000, $this->balance());
    }

    public function test_an_unfinished_or_short_payment_adds_nothing(): void
    {
        $before = $this->balance();
        foreach ([[100, 'success'], [1_500_000, 'abandoned']] as [$amount, $status]) {
            Http::swap(new Factory);
            $this->fakePaystack($amount, $status);
            $this->actingAs($this->user)->get("/{$this->team->slug}/calling/billing/return?reference={$this->payment()->reference}")->assertSessionHas('error');
        }

        $this->assertSame($before, $this->balance());
    }

    public function test_another_workspaces_payment_cannot_be_claimed(): void
    {
        $this->fakePaystack();
        [$other, $theirs] = $this->tenant();

        $this->actingAs($other)->get("/{$theirs->slug}/calling/billing/return?reference={$this->payment()->reference}")->assertNotFound();
    }

    public function test_only_a_signed_notice_credits_the_account(): void
    {
        $this->fakePaystack();
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $this->payment()->reference]]);
        $before = $this->balance();
        $send = fn (string $signature) => $this->call('POST', '/webhooks/payments/paystack', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], content: $body);

        $send('wrong')->assertUnauthorized();
        $this->assertSame($before, $this->balance());

        $send(hash_hmac('sha512', $body, 'sk_test_x'))->assertOk();
        $this->assertSame($before + 1000, $this->balance());
    }
}
