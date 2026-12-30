<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Mobile\Challenges;
use App\Calling\Mobile\GoogleIdentity;
use App\Calling\Mobile\MobileError;
use App\Calling\Mobile\NewAccounts;
use App\Calling\Mobile\Sessions;
use App\Calling\Support\PhoneRegions;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\MobileChallenge;
use App\Models\MobileDevice;
use App\Models\MobileRefreshToken;
use App\Models\User;
use App\Rules\TeamName;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const TRIES_A_MINUTE = 6;

    public function __construct(private readonly Challenges $challenges, private readonly Sessions $sessions) {}

    public function signUp(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim($request->string('email')->value()))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'businessName' => ['required', 'string', 'max:191', new TeamName],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', Rule::in(array_keys((array) config('countries')))],
            'password' => $this->passwordRules(),
            'consent.accepted' => ['required', 'accepted'],
            'consent.termsVersion' => ['required', 'string', 'max:40'],
        ], ['country.in' => 'We do not work in that country yet.', 'consent.accepted.accepted' => 'You need to accept this to go on.']);
        $phone = PhoneRegions::normalize($data['phone'], $data['country'])
            ?? throw ValidationException::withMessages(['phone' => 'Enter a full phone number.']);
        if (User::query()->where('email', $data['email'])->exists()) {
            throw new MobileError(409, 'email_taken', 'That email already has an account. Sign in instead.');
        }

        return response()->json($this->challenges->forSignUp([
            'name' => $data['name'], 'business' => $data['businessName'], 'email' => $data['email'], 'phone' => $phone, 'country' => $data['country'],
            'password' => Hash::make($data['password']), 'terms_version' => $data['consent']['termsVersion'], 'terms_accepted_at' => now()->toDateTimeString(),
        ]), 201);
    }

    public function signIn(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        $email = mb_strtolower(trim($data['email']));
        $key = 'mobile-sign-in:'.sha1($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, self::TRIES_A_MINUTE)) {
            throw new MobileError(429, 'rate_limited', 'Too many tries. Wait a minute and try again.', retryAfter: RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);

        $user = User::query()->where('email', $email)->first();
        // Checked against something either way, so the time taken does not tell who has an account.
        if (! Hash::check($data['password'], $user->password ?? $this->nobody()) || ! $user) {
            throw new MobileError(401, 'invalid_credentials', 'That email or password isn\'t right.');
        }
        $this->refuseSuspended($user);

        return response()->json($this->challenges->forUser($user));
    }

    public function verify(Request $request, NewAccounts $accounts): JsonResponse
    {
        $data = $this->withDevice($request, ['code' => ['required', 'string', 'digits:6']]);

        return $this->signedIn($this->challenges->verify($data['challengeId'], $data['code']), $data, $accounts);
    }

    public function recovery(Request $request, NewAccounts $accounts): JsonResponse
    {
        $data = $this->withDevice($request, ['recoveryCode' => ['required', 'string', 'max:40']]);

        return $this->signedIn($this->challenges->recover($data['challengeId'], trim($data['recoveryCode'])), $data, $accounts);
    }

    public function resend(Request $request): JsonResponse
    {
        $data = $request->validate(['challengeId' => ['required', 'string', 'max:40'], 'method' => ['required', Rule::in(['sms', 'call'])]]);

        return response()->json($this->challenges->resend($data['challengeId'], $data['method']));
    }

    public function refresh(Request $request): JsonResponse
    {
        return response()->json($this->sessions->refresh($request->validate(['refreshToken' => ['required', 'string', 'max:100']])['refreshToken']));
    }

    /** Works with an access token that has run out, too: someone signing out must not be told to sign in first. */
    public function signOut(Request $request): Response
    {
        $data = $request->validate(['refreshToken' => ['nullable', 'string', 'max:100'], 'deviceId' => ['nullable', 'string', 'max:64']]);
        $bearer = $request->bearerToken();
        $access = $bearer ? ApiToken::query()->where('token', hash('sha256', $bearer))->whereNotNull('mobile_session_id')->first() : null;
        $session = $access?->mobile_session_id ?? MobileRefreshToken::query()->where('token', hash('sha256', (string) ($data['refreshToken'] ?? '')))->value('mobile_session_id');
        if ($session) {
            MobileDevice::query()->where('mobile_session_id', $session)->delete();
        }
        $this->sessions->stop($data['refreshToken'] ?? null, $access);

        return response()->noContent();
    }

    /** The same answer whether or not there is such an account. */
    public function forgot(Request $request): Response
    {
        Password::sendResetLink(['email' => mb_strtolower(trim($request->validate(['email' => ['required', 'email', 'max:255']])['email']))]);

        return response()->noContent(202);
    }

    public function reset(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'password' => $this->passwordRules()]);
        // A new password signs every phone out (see User).
        $status = Password::reset(['token' => $data['token'], 'email' => mb_strtolower(trim($data['email'])), 'password' => $data['password']],
            fn (User $user, string $password) => $user->forceFill(['password' => $password])->save());
        if ($status !== Password::PASSWORD_RESET) {
            throw new MobileError(410, 'challenge_expired', 'That link is too old. Ask for a new one.');
        }

        return response()->noContent();
    }

    public function google(Request $request, GoogleIdentity $google): JsonResponse
    {
        if (! $google->available()) {
            throw MobileError::unavailable('Google sign-in is not ready yet. Use your email.');
        }
        $data = $request->validate(['idToken' => ['required', 'string', 'max:4096'], 'remember' => ['sometimes', 'boolean'], 'deviceName' => ['nullable', 'string', 'max:100']]);
        $profile = $google->read($data['idToken']);
        $user = User::query()->where('email', $profile['email'])->first();
        if (! $user) {
            return response()->json(['status' => 'needs_details', 'session' => null, 'profile' => $profile]);
        }
        $this->refuseSuspended($user);
        // Google's word does not replace someone's authenticator app, nor an address our side has never seen proven.
        if ($user->hasEnabledTwoFactorAuthentication() || ! $user->hasVerifiedEmail()) {
            throw new MobileError(403, 'forbidden', 'Sign in to this account with your email and password.');
        }

        return response()->json(['status' => 'signed_in', 'session' => $this->sessions->start($user, $data['deviceName'] ?? 'Phone', $data['remember'] ?? true), 'profile' => null]);
    }

    /** @param  array<string, mixed>  $data */
    private function signedIn(MobileChallenge $challenge, array $data, NewAccounts $accounts): JsonResponse
    {
        $user = $challenge->user ?? $accounts->open($challenge->sign_up);
        $this->refuseSuspended($user);
        if ($challenge->channel === 'email' && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified(); // the code came to that address
        }

        return response()->json($this->sessions->start($user, $data['deviceName'] ?? 'Phone', $data['remember'] ?? false));
    }

    private function refuseSuspended(User $user): void
    {
        if ($user->suspended_at) {
            throw new MobileError(403, 'forbidden', 'This account is suspended. Contact support.');
        }
    }

    /** @param  array<string, mixed>  $rules  @return array<string, mixed> */
    private function withDevice(Request $request, array $rules): array
    {
        return $request->validate($rules + ['challengeId' => ['required', 'string', 'max:40'], 'remember' => ['sometimes', 'boolean'], 'deviceName' => ['nullable', 'string', 'max:100']]);
    }

    /** @return list<mixed> eight characters of at least two kinds, and never one known from a leak */
    private function passwordRules(): array
    {
        $kinds = function (string $attribute, mixed $value, Closure $fail): void {
            $found = array_filter(['/[a-z]/', '/[A-Z]/', '/\d/', '/[^A-Za-z\d]/'], fn (string $kind) => preg_match($kind, (string) $value) === 1);
            if (count($found) < 2) {
                $fail('Use at least two of: small letters, capitals, numbers and symbols.');
            }
        };

        return ['required', 'string', 'max:255', app()->isProduction() ? PasswordRule::min(8)->uncompromised() : PasswordRule::min(8), $kinds];
    }

    /** A real hash that no password matches. */
    private function nobody(): string
    {
        return cache()->rememberForever('mobile:no-account-hash', fn () => Hash::make(bin2hex(random_bytes(20))));
    }
}
