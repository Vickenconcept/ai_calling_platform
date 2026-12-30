<?php

namespace Tests\Feature\Mobile;

use App\Jobs\PublishAgentJob;
use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\MobileSession;
use App\Models\User;
use App\Notifications\SignInCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    private const AUTH = '/api/mobile/v1/auth/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Notification::fake();
        Queue::fake();
    }

    private function sentCode(): string
    {
        $code = '';
        Notification::assertSentTo(new AnonymousNotifiable, SignInCode::class, function (SignInCode $note) use (&$code) {
            $code = $note->code;

            return true;
        });

        return $code;
    }

    /** @param  array<string, mixed>  $change  @return array<string, mixed> */
    private function form(array $change = []): array
    {
        return array_replace([
            'name' => 'Ada Obi', 'businessName' => 'Riverside Dental', 'email' => 'Ada@example.com', 'phone' => '0803 555 0192', 'country' => 'NG',
            'password' => 'correct-horse-9', 'consent' => ['accepted' => true, 'termsVersion' => '2026-12-01'],
        ], $change);
    }

    public function test_a_sign_up_becomes_an_account_only_when_the_code_is_right(): void
    {
        $challenge = $this->postJson(self::AUTH.'sign-up', $this->form())
            ->assertCreated()->assertJsonPath('maskedPhone', '+234 ••• ••• 0192')->assertJsonPath('resendAfter', 42)->json('challengeId');
        $this->assertSame(0, User::query()->count());
        $code = $this->sentCode();

        $wrong = $code === '111111' ? '222222' : '111111';
        $this->postJson(self::AUTH.'verify', ['challengeId' => $challenge, 'code' => $wrong])->assertUnauthorized()->assertJsonPath('error.code', 'code_invalid');
        $access = $this->postJson(self::AUTH.'verify', ['challengeId' => $challenge, 'code' => $code, 'remember' => true, 'deviceName' => 'Pixel 8'])
            ->assertOk()->assertJsonPath('user.email', 'ada@example.com')->json('accessToken');

        $user = User::query()->sole();
        $this->assertSame(['+2348035550192', 'NG', '2026-12-01'], [$user->phone, $user->country, $user->terms_version]);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('correct-horse-9', $user->password));
        // The app cannot make agents, so there is one from the start.
        $this->assertSame(1, Agent::withoutGlobalScopes()->where('team_id', $user->current_team_id)->count());
        Queue::assertPushed(PublishAgentJob::class);

        $this->withToken($access)->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('workspaces.0.name', 'Riverside Dental')->assertJsonPath('workspaces.0.role', 'Owner');
        $this->postJson(self::AUTH.'verify', ['challengeId' => $challenge, 'code' => $code])->assertStatus(410)->assertJsonPath('error.code', 'challenge_expired');
    }

    public function test_a_sign_up_is_checked_field_by_field(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson(self::AUTH.'sign-up', $this->form(['email' => 'taken@example.com']))->assertConflict()->assertJsonPath('error.code', 'email_taken');
        $fields = $this->postJson(self::AUTH.'sign-up', $this->form(['password' => 'onlysmall', 'country' => 'XX', 'consent' => ['accepted' => false, 'termsVersion' => '1']]))
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->json('error.fields');
        $this->assertEqualsCanonicalizing(['password', 'country', 'consent.accepted'], array_keys($fields));
        Notification::assertNothingSent();
    }

    public function test_an_unknown_email_and_a_wrong_password_get_the_same_answer(): void
    {
        $user = User::factory()->create();

        $wrong = $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'nope'])->assertUnauthorized()->json('error');
        $unknown = $this->postJson(self::AUTH.'sign-in', ['email' => 'nobody@example.com', 'password' => 'nope'])->assertUnauthorized()->json('error');
        unset($wrong['requestId'], $unknown['requestId']);
        $this->assertSame($wrong, $unknown);
        $this->assertSame('invalid_credentials', $wrong['code']);
    }

    public function test_guessing_is_stopped(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 6; $i++) {
            $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'nope'])->assertUnauthorized();
        }
        $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests()
            ->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');
    }

    public function test_many_people_behind_one_address_can_sign_in(): void
    {
        for ($i = 0; $i < 40; $i++) {
            $this->postJson(self::AUTH.'refresh', ['refreshToken' => "rt_{$i}"])->assertUnauthorized();
        }
        for ($i = 0; $i < 20; $i++) {
            $this->postJson(self::AUTH.'refresh', ['refreshToken' => 'rt_same'])->assertUnauthorized();
        }
        $this->postJson(self::AUTH.'refresh', ['refreshToken' => 'rt_same'])->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_five_wrong_codes_cancel_the_sign_in(): void
    {
        $user = User::factory()->create();
        $challenge = $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('challengeId');
        $code = $this->sentCode();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::AUTH.'verify', ['challengeId' => $challenge, 'code' => $wrong])->assertUnauthorized();
        }
        $this->postJson(self::AUTH.'verify', ['challengeId' => $challenge, 'code' => $code])->assertStatus(410);
    }

    public function test_a_code_can_be_sent_again_after_a_wait_and_replaces_the_first(): void
    {
        $user = User::factory()->create();
        $challenge = $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'password'])->json('challengeId');

        $this->postJson(self::AUTH.'resend', ['challengeId' => $challenge, 'method' => 'sms'])->assertTooManyRequests();
        $this->travel(43)->seconds();
        $this->postJson(self::AUTH.'resend', ['challengeId' => $challenge, 'method' => 'sms'])->assertOk()->assertJsonPath('challengeId', $challenge);
        $this->postJson(self::AUTH.'resend', ['challengeId' => $challenge, 'method' => 'call'])->assertServiceUnavailable()->assertJsonPath('error.code', 'unavailable');
        Notification::assertSentTimes(SignInCode::class, 2);
    }

    public function test_someone_with_two_step_sign_in_can_use_a_recovery_code_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $sign = fn () => $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonPath('channel', 'authenticator')->json('challengeId');

        $this->postJson(self::AUTH.'recovery', ['challengeId' => $sign(), 'recoveryCode' => 'recovery-code-1'])->assertOk()->assertJsonStructure(['accessToken', 'refreshToken', 'user']);
        $this->postJson(self::AUTH.'recovery', ['challengeId' => $sign(), 'recoveryCode' => 'recovery-code-1'])->assertUnauthorized();
        Notification::assertNothingSent();
    }

    public function test_a_refresh_token_used_twice_ends_the_session(): void
    {
        $user = User::factory()->create();
        $first = $this->signInOnPhone($user);
        $second = $this->postJson(self::AUTH.'refresh', ['refreshToken' => $first['refreshToken']])->assertOk()->json();
        $this->withToken($second['accessToken'])->getJson('/api/mobile/v1/me')->assertOk();

        $this->travel(2)->minutes();
        $this->postJson(self::AUTH.'refresh', ['refreshToken' => $first['refreshToken']])->assertUnauthorized()->assertJsonPath('error.code', 'token_invalid');
        $this->postJson(self::AUTH.'refresh', ['refreshToken' => $second['refreshToken']])->assertUnauthorized();
        $this->withToken($second['accessToken'])->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_an_access_token_runs_out_and_says_so(): void
    {
        $this->signInOnPhone(User::factory()->create());
        $this->travel(16)->minutes();
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'token_expired');
    }

    public function test_the_two_apis_do_not_take_each_others_keys(): void
    {
        $user = User::factory()->create();
        $this->withToken(ApiToken::issue($user, 'Server'))->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_signing_out_ends_the_session_and_its_alerts(): void
    {
        $user = User::factory()->create();
        $tokens = $this->signInOnPhone($user);
        $this->putJson('/api/mobile/v1/me/devices/d6b0c6b2-0c1e-4e6e', ['platform' => 'android', 'pushToken' => 'ExponentPushToken[x]'])->assertNoContent();
        $this->travel(20)->minutes(); // the access token has run out

        $this->postJson(self::AUTH.'sign-out', ['refreshToken' => $tokens['refreshToken']])->assertNoContent();
        $this->assertSame([0, 0], [MobileSession::query()->count(), $user->mobileDevices()->count()]);
    }

    public function test_a_new_password_signs_every_phone_out(): void
    {
        $user = User::factory()->create();
        $this->signInOnPhone($user);
        $token = Password::createToken($user);

        $this->postJson(self::AUTH.'password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);
        $this->postJson(self::AUTH.'password/reset', ['token' => 'wrong', 'email' => $user->email, 'password' => 'new-password-42'])->assertStatus(410);
        $this->postJson(self::AUTH.'password/reset', ['token' => $token, 'email' => $user->email, 'password' => 'new-password-42'])->assertNoContent();
        $this->assertTrue(Hash::check('new-password-42', $user->refresh()->password));
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_a_suspended_person_cannot_sign_in(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();
        $this->postJson(self::AUTH.'sign-in', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_google_sign_in_says_when_it_is_not_set_up(): void
    {
        config(['calling.mobile.google_client_ids' => []]);
        $this->postJson(self::AUTH.'google', ['idToken' => 'x'])->assertServiceUnavailable();
        $this->getJson('/api/mobile/v1/app/config?platform=android')->assertOk()->assertJsonPath('features.googleSignIn', false)
            ->assertJsonPath('deleteRequestUrl', url('/delete-request'))->assertJsonPath('billingUrl', url('/billing'));
    }

    public function test_an_app_that_is_too_old_is_told_to_update(): void
    {
        config(['calling.mobile.minimum_version.android' => '1.2.0']);
        $this->withHeaders(['X-Platform' => 'android', 'X-App-Version' => '1.1.9'])->postJson(self::AUTH.'sign-in', [])->assertStatus(426)->assertJsonPath('error.code', 'update_required');
        $this->withHeaders(['X-Platform' => 'android', 'X-App-Version' => '1.10.0'])->postJson(self::AUTH.'sign-in', [])->assertUnprocessable();
    }
}
