<?php

namespace Tests\Feature\Calling;

use App\Calling\Appointments\AppointmentBook;
use App\Calling\Billing\Credits;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\NumberRentals;
use App\Calling\Payments\Payments;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\Payment;
use App\Models\PhoneNumber;
use App\Models\User;
use App\Notifications\NumberRentOverdue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class NumberRentTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['inertia.ssr.enabled' => false, 'app.admin_email' => 'boss@example.com', 'calling.default_voice_provider' => 'fake']);
        Notification::fake();
        $this->travelTo('2026-12-10 09:00:00');
    }

    private function rented($team): PhoneNumber
    {
        $number = $this->number($team, ['source' => 'managed', 'provider_number_id' => 'n-1', 'monthly_cost_cents' => 500, 'setup_cost_cents' => 100]);
        app(NumberRentals::class)->start($number);

        return $number;
    }

    public function test_a_number_is_charged_once_at_the_start_and_once_every_month(): void
    {
        [, $team] = $this->tenant();
        $this->grantCredit($team, 5000);
        $number = $this->rented($team);
        app(NumberRentals::class)->start($number);
        $this->assertSame(4400, app(Credits::class)->balanceCents($team->id));

        app(NumberRentals::class)->renewDue();
        $this->assertSame(4400, app(Credits::class)->balanceCents($team->id), 'charged before the month was over');

        $this->travelTo('2027-01-10 10:00:00');
        app(NumberRentals::class)->renewDue();
        app(NumberRentals::class)->renewDue();

        $this->assertSame(3900, app(Credits::class)->balanceCents($team->id));
        $this->assertSame('2027-02-10', $number->refresh()->rent_paid_until->toDateString());
    }

    public function test_an_unpaid_number_rests_and_comes_back_when_credit_is_added(): void
    {
        [$user, $team] = $this->tenant();
        [, $platform] = $this->tenant();
        $shared = $this->number($platform, ['shared' => true, 'e164' => '+2348000000001']);
        $this->grantCredit($team, 700);
        $number = $this->rented($team);

        $this->travelTo('2027-01-10 10:00:00');
        app(NumberRentals::class)->renewDue();
        app(NumberRentals::class)->renewDue();

        Notification::assertSentToTimes($user, NumberRentOverdue::class, 1);
        $this->assertSame(100, app(Credits::class)->balanceCents($team->id));
        $this->assertSame([$shared->id], app(CallingNumbers::class)->available($team->id)->modelKeys());

        $this->grantCredit($team, 1000);
        app(NumberRentals::class)->renewDue();

        $this->assertNull($number->refresh()->rent_overdue_since);
        $this->assertSame([$number->id], app(CallingNumbers::class)->available($team->id)->modelKeys());
        $this->assertSame(600, app(Credits::class)->balanceCents($team->id));
    }

    public function test_a_payment_nobody_told_us_about_is_found_and_credited_once(): void
    {
        config(['calling.payments.paystack.secret_key' => 'sk_test']);
        [$user, $team] = $this->tenant();
        $payment = Payment::withoutGlobalScopes()->create(['team_id' => $team->id, 'user_id' => $user->id, 'gateway' => 'paystack', 'reference' => 'pay-1', 'amount_cents' => 1000, 'charge_minor' => 1500000, 'currency' => 'NGN']);
        Http::fake(['api.paystack.co/*' => Http::response(['data' => ['status' => 'success', 'amount' => 1500000, 'currency' => 'NGN']])]);
        $this->travel(20)->minutes();

        app(Payments::class)->confirmPending();
        app(Payments::class)->confirmPending();

        $this->assertSame('paid', $payment->refresh()->status);
        $this->assertSame(1000, app(Credits::class)->balanceCents($team->id));
        $this->actingAs($user)->get("/{$team->slug}/dashboard")->assertInertia(fn ($page) => $page->where('credit.cents', 1000)->where('credit.state', 'good'));
    }

    public function test_an_appointment_from_an_incoming_call_keeps_the_callers_number(): void
    {
        [, $team] = $this->tenant();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'direction' => 'inbound', 'from_number' => '+2348000000001', 'to_number' => '+14155550123', 'idempotency_key' => 'in', 'status' => 'completed']);

        app(AppointmentBook::class)->record($call, ['change' => 'booked', 'date' => '2026-12-12', 'time' => '10:00', 'purpose' => 'Visit']);

        $this->assertSame('+14155550123', Appointment::withoutGlobalScopes()->sole()->phone);
    }

    public function test_the_api_never_names_a_shared_number(): void
    {
        [, $platform] = $this->tenant();
        $this->number($platform, ['shared' => true, 'e164' => '+2348000000001']);
        [$user, $team] = $this->tenant();
        $this->number($team, ['e164' => '+2348000000099']);
        foreach (['+2348000000001', '+2348000000099'] as $from) {
            Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'from_number' => $from, 'to_number' => '+14155550123', 'idempotency_key' => $from, 'status' => 'completed']);
        }
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'test'])->json('token');

        $numbers = $this->withToken($token)->getJson("/api/v1/workspaces/{$team->slug}/numbers")->assertOk();
        $calls = $this->withToken($token)->getJson("/api/v1/workspaces/{$team->slug}/calls")->assertOk();

        $this->assertTrue($numbers->json('uses_platform_numbers'));
        $this->assertStringNotContainsString('2348000000001', $numbers->content().$calls->content());
        $this->assertEqualsCanonicalizing([null, '+2348000000099'], array_column($calls->json('data'), 'from_number'));
    }

    public function test_a_resting_platform_number_is_never_charged_to_the_platform(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $number = $this->rented($admin->currentTeam);
        $this->travelTo('2027-01-10 10:00:00');

        app(NumberRentals::class)->renewDue();

        $this->assertNull($number->refresh()->rent_overdue_since);
        $this->assertSame(0, app(Credits::class)->balanceCents($admin->currentTeam->id));
    }
}
