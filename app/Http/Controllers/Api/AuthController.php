<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Team;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

#[Group('Authentication', description: 'Sign people in from an app, and get the token every other request needs. Integrations that run on a server should use an API key from the Developers page instead, which never expires and stays inside one workspace.', weight: 10)]
class AuthController extends Controller
{
    /**
     * Create an account
     *
     * Creates the account with a first workspace and signs this device in. `device_name` is a label you choose for the phone or app, such as `Ada's iPhone`; the person sees it in their list of signed-in devices.
     *
     * The answer holds the `token` to send on every other request as `Authorization: Bearer <token>`. It is shown once. A verification email is sent, and most workspace endpoints answer `403` until the address is verified.
     */
    public function register(Request $request, CreatesNewUsers $creator): JsonResponse
    {
        $request->validate(['device_name' => ['required', 'string', 'max:100']]);
        $user = $creator->create($request->only(['name', 'email', 'password', 'password_confirmation']));
        event(new Registered($user));

        return $this->signedIn($user, $request->string('device_name')->toString(), 201);
    }

    /**
     * Sign in
     *
     * Exchanges an email and password for a `token`, valid for 90 days. When two-step sign-in is on for the account, send `code` (from the authenticator app) or one `recovery_code`; without it the answer is `422` with an error on `code`. A suspended account answers `422`.
     *
     * Sign-in is limited to 6 attempts a minute.
     */
    public function login(Request $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);
        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        if ($user->suspended_at) {
            throw ValidationException::withMessages(['email' => 'This account is suspended. Contact support.']);
        }
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->checkSecondFactor($user, $data, $twoFactor);
        }

        return $this->signedIn($user, $data['device_name']);
    }

    /**
     * Send a password reset link
     *
     * Always answers the same way, whether or not the address has an account, so it cannot be used to find out who has one.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        Password::sendResetLink($request->validate(['email' => ['required', 'email']]));

        // The same answer either way, so it cannot be used to find accounts.
        return response()->json(['message' => 'If that address has an account, a reset link is on its way.']);
    }

    /**
     * Resend the verification email
     *
     * Not available to API keys.
     */
    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'Check your email.']);
    }

    /**
     * Get the signed-in user
     *
     * The person and the workspaces they belong to. Use a workspace's `slug` in the paths of the other endpoints. `current` marks the one they last used.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    /**
     * Sign out this device
     *
     * Ends only the token used for this request; the person stays signed in on other devices. Not available to API keys.
     */
    public function logout(Request $request): JsonResponse
    {
        ApiToken::findValid($request->bearerToken())?->delete();

        return response()->json(status: 204);
    }

    /** @param  array<string, mixed>  $data */
    private function checkSecondFactor(User $user, array $data, TwoFactorAuthenticationProvider $twoFactor): void
    {
        if (! empty($data['recovery_code']) && in_array($data['recovery_code'], $user->recoveryCodes(), true)) {
            $user->replaceRecoveryCode($data['recovery_code']);

            return;
        }
        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        if (empty($data['code']) || ! $twoFactor->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Enter the code from your authenticator app.']);
        }
    }

    private function signedIn(User $user, string $device, int $status = 200): JsonResponse
    {
        return response()->json(['token' => ApiToken::issue($user, $device)] + $this->profile($user), $status);
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'verified' => $user->hasVerifiedEmail()],
            'workspaces' => $user->teams()->get()->map(fn (Team $team) => [
                'slug' => $team->slug, 'name' => $team->name, 'current' => $user->isCurrentTeam($team),
            ])->values(),
        ];
    }
}
