<?php

namespace Tests\Feature\Calling;

use App\Models\PhoneNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        [$this->admin] = $this->tenant();
        config(['app.admin_email' => $this->admin->email]);
    }

    public function test_customers_cannot_manage_or_impersonate_anyone(): void
    {
        [$user] = $this->tenant();
        [$other] = $this->tenant();

        $this->actingAs($user)->get('/admin/users')->assertNotFound();
        $this->actingAs($user)->post("/admin/users/{$other->id}/impersonate")->assertNotFound();
        $this->actingAs($user)->delete("/admin/users/{$other->id}")->assertNotFound();
        $this->actingAs($user)->post('/impersonation/stop')->assertForbidden();
    }

    public function test_the_admin_creates_edits_and_deletes_a_user(): void
    {
        $this->actingAs($this->admin)->post('/admin/users', ['name' => 'Bola', 'email' => 'bola@example.test', 'password' => 'a-long-password-1!', 'verified' => true])->assertRedirect();
        $bola = User::where('email', 'bola@example.test')->firstOrFail();
        $this->assertTrue($bola->hasVerifiedEmail());
        $this->assertNotNull($bola->currentTeam);

        $this->actingAs($this->admin)->put("/admin/users/{$bola->id}", ['name' => 'Bola A', 'email' => 'bola@example.test', 'password' => '', 'verified' => true])->assertSessionHas('success');
        $this->actingAs($this->admin)->get("/admin/users/{$bola->id}")->assertOk()->assertInertia(fn ($p) => $p->where('account.name', 'Bola A'));

        $this->actingAs($this->admin)->delete("/admin/users/{$bola->id}")->assertSessionHas('success');
        $this->assertNull(User::find($bola->id));
    }

    public function test_impersonating_signs_in_as_the_customer_and_back(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/impersonate")->assertRedirect("/{$team->slug}/dashboard");
        $this->assertAuthenticatedAs($user);

        $this->post('/impersonation/stop')->assertRedirect('/admin/users');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_a_suspended_user_is_signed_out_and_the_admin_cannot_be_suspended(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($this->admin)->put("/admin/users/{$user->id}/suspension", ['suspended' => true])->assertSessionHas('success');
        $this->actingAs($user->refresh())->get("/{$team->slug}/dashboard")->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->admin)->put("/admin/users/{$this->admin->id}/suspension", ['suspended' => true])->assertForbidden();
    }

    public function test_a_user_with_numbers_bought_here_cannot_be_deleted(): void
    {
        [$user, $team] = $this->tenant();
        $number = $this->number($team);
        PhoneNumber::withoutGlobalScopes()->whereKey($number->id)->update(['source' => 'managed']);

        $this->actingAs($this->admin)->delete("/admin/users/{$user->id}")->assertSessionHas('error');

        $this->assertNotNull(User::find($user->id));
    }
}
