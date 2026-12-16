<?php

namespace Tests\Feature\Calling;

use App\Calling\Billing\Credits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    public function test_only_a_verified_address_in_the_admin_list_gets_in(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->get('/admin')->assertNotFound();
        $this->actingAs($user)->post("/admin/workspaces/{$team->id}/credit", ['amount' => 5])->assertNotFound();

        config(['app.admin_email' => 'someone@else.test, '.strtoupper($user->email)]);
        $this->actingAs($user)->get('/admin')->assertOk()->assertInertia(fn ($p) => $p->component('admin/Index'));

        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->get('/admin')->assertRedirect();
        $this->assertFalse($user->isPlatformAdmin());
    }

    public function test_the_admin_can_add_credit_and_change_prices(): void
    {
        [$user, $team] = $this->tenant();
        config(['app.admin_email' => $user->email]);

        $this->actingAs($user)->post("/admin/workspaces/{$team->id}/credit", ['amount' => '12.50'])->assertSessionHas('success');
        $this->actingAs($user)->put('/admin/settings', [
            'price_cents_per_minute' => 30, 'number_monthly_cents' => 700, 'number_markup_percent' => 50,
            'calls_paused' => false,
        ])->assertSessionHas('success');

        $this->assertSame(1250, app(Credits::class)->balanceCents($team->id));
        $this->assertSame([30, 700], [config('calling.billing.price_cents_per_minute'), config('calling.numbers.monthly_fee_cents')]);
    }
}
