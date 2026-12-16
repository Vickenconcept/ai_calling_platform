<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user, array $extra = [])
    {
        return $this->postJson('/api/v1/auth/login', $extra + ['email' => $user->email, 'password' => 'password', 'device_name' => 'Phone']);
    }

    public function test_signing_in_gives_a_token_that_opens_the_account(): void
    {
        $user = User::factory()->create();

        $token = $this->login($user)->assertOk()->assertJsonPath('user.email', $user->email)->json('token');

        $this->assertDatabaseMissing('api_tokens', ['token' => $token]);
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('workspaces.0.slug', $user->currentTeam->slug);
    }

    public function test_a_wrong_password_and_a_suspended_account_get_no_token(): void
    {
        $user = User::factory()->create();
        $this->login($user, ['password' => 'nope'])->assertJsonValidationErrors('email');

        $user->forceFill(['suspended_at' => now()])->save();
        $this->login($user)->assertJsonValidationErrors('email');

        $this->assertSame(0, ApiToken::count());
    }

    public function test_an_account_with_two_factor_needs_a_code_or_a_recovery_code(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $recovery = $user->recoveryCodes()[0];

        $this->login($user)->assertJsonValidationErrors('code');
        $this->login($user, ['recovery_code' => $recovery])->assertOk();
        $this->login($user, ['recovery_code' => $recovery])->assertJsonValidationErrors('code');
    }

    public function test_logout_suspension_and_a_new_password_end_the_session(): void
    {
        $user = User::factory()->create();
        $first = ApiToken::issue($user, 'one');

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertSame(0, ApiToken::count());

        ApiToken::issue($user, 'two');
        $user->update(['password' => 'a-new-password']);
        $this->assertSame(0, ApiToken::count());

        ApiToken::issue($user, 'three');
        $user->forceFill(['suspended_at' => now()])->save();
        $this->assertSame(0, ApiToken::count());
    }

    public function test_an_expired_or_missing_token_is_refused_as_json(): void
    {
        $user = User::factory()->create();
        $token = ApiToken::issue($user, 'old');
        $this->travel(ApiToken::LIFETIME_DAYS + 1)->days();

        $this->withToken($token)->get('/api/v1/me')->assertUnauthorized()->assertHeader('content-type', 'application/json');
    }

    public function test_registering_creates_a_workspace_that_waits_for_email_verification(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Person', 'email' => 'new@example.com', 'device_name' => 'Phone',
            'password' => 'password-123', 'password_confirmation' => 'password-123',
        ])->assertCreated()->assertJsonPath('user.verified', false);

        $slug = $response->json('workspaces.0.slug');
        $this->withToken($response->json('token'))->getJson("/api/v1/workspaces/{$slug}/dashboard")->assertForbidden();
    }
}
