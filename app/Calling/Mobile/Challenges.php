<?php

namespace App\Calling\Mobile;

use App\Models\MobileChallenge;
use App\Models\User;
use App\Notifications\SignInCode;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Throwable;

/**
 * The second step of signing in. The code goes to the person's email; someone who has turned on two-step sign-in
 * uses their authenticator app instead, as on the web. A sign-up waits here too, so an account only exists once
 * its email address is proven.
 */
class Challenges
{
    private const MINUTES = 10;

    private const TRIES = 5;

    private const RESEND_SECONDS = 42;

    private const SENDS = 5;

    /** Codes one address may be sent in an hour, however many sign-ins are begun. */
    private const HOURLY = 15;

    public function __construct(private readonly TwoFactorAuthenticationProvider $authenticator) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        return $this->open(['user_id' => $user->id, 'channel' => $user->hasEnabledTwoFactorAuthentication() ? 'authenticator' : 'email'], $user->email);
    }

    /**
     * @param  array<string, mixed>  $signUp
     * @return array<string, mixed>
     */
    public function forSignUp(array $signUp): array
    {
        return $this->open(['sign_up' => $signUp, 'channel' => 'email'], $signUp['email']);
    }

    /** @return array<string, mixed> */
    public function resend(string $id, string $method): array
    {
        $challenge = $this->find($id);
        if ($method === 'call') {
            throw MobileError::unavailable('We can\'t call you with a code yet. Use the code in your email.');
        }
        if ($challenge->channel === 'authenticator') {
            return $this->present($challenge); // their app makes the codes: there is nothing to send
        }
        $wait = self::RESEND_SECONDS - (int) $challenge->sent_at->diffInSeconds(now());
        if ($wait > 0) {
            throw new MobileError(429, 'rate_limited', "Wait {$wait} seconds, then ask again.", retryAfter: $wait);
        }
        if ($challenge->sends >= self::SENDS) {
            throw new MobileError(429, 'rate_limited', 'Too many codes sent. Go back and sign in again.', retryAfter: 600);
        }

        $code = $this->code();
        $challenge->update(['code' => $this->hash($challenge->id, $code), 'sends' => $challenge->sends + 1, 'sent_at' => now(), 'expires_at' => now()->addMinutes(self::MINUTES)]);
        $this->send($this->email($challenge), $code);

        return $this->present($challenge);
    }

    /** Checks the code and uses the challenge up. */
    public function verify(string $id, string $code): MobileChallenge
    {
        $challenge = $this->find($id);
        $this->countTry($challenge);

        $right = $challenge->channel === 'authenticator'
            ? $this->authenticator->verify(Fortify::currentEncrypter()->decrypt((string) $challenge->user?->two_factor_secret), $code)
            : hash_equals((string) $challenge->code, $this->hash($challenge->id, $code));

        return $right ? $this->spend($challenge) : throw new MobileError(401, 'code_invalid', 'That code isn\'t right. Check it and try again.');
    }

    public function recover(string $id, string $recoveryCode): MobileChallenge
    {
        $challenge = $this->find($id);
        $this->countTry($challenge);
        $user = $challenge->user;

        if (! $user?->hasEnabledTwoFactorAuthentication() || ! in_array($recoveryCode, $user->recoveryCodes(), true)) {
            throw new MobileError(401, 'code_invalid', 'That recovery code isn\'t right, or it has been used.');
        }
        $spent = $this->spend($challenge);
        $user->replaceRecoveryCode($recoveryCode);

        return $spent;
    }

    /** @param  array<string, mixed>  $for  @return array<string, mixed> */
    private function open(array $for, string $email): array
    {
        $key = 'mobile-code:'.sha1($email);
        if (RateLimiter::tooManyAttempts($key, self::HOURLY)) {
            throw new MobileError(429, 'rate_limited', 'Too many sign-ins. Try again later.', retryAfter: RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);

        $id = 'chl_'.Str::random(32);
        $code = $for['channel'] === 'email' ? $this->code() : null;
        $challenge = MobileChallenge::query()->create($for + [
            'id' => $id, 'code' => $code ? $this->hash($id, $code) : null, 'sent_at' => now(), 'expires_at' => now()->addMinutes(self::MINUTES),
        ]);
        if ($code) {
            $this->send($email, $code);
        }

        return $this->present($challenge);
    }

    private function find(string $id): MobileChallenge
    {
        $challenge = MobileChallenge::query()->with('user')->find($id);
        if (! $challenge || $challenge->expires_at->isPast() || $challenge->attempts >= self::TRIES) {
            throw new MobileError(410, 'challenge_expired', 'That code is too old. Sign in again to get a new one.');
        }

        return $challenge;
    }

    /** Counted before looking, so tries sent at the same moment cannot go past the limit. */
    private function countTry(MobileChallenge $challenge): void
    {
        if (! MobileChallenge::query()->whereKey($challenge->id)->where('attempts', '<', self::TRIES)->increment('attempts')) {
            throw new MobileError(410, 'challenge_expired', 'That code is too old. Sign in again to get a new one.');
        }
    }

    /** Only one request can use it. */
    private function spend(MobileChallenge $challenge): MobileChallenge
    {
        if (! MobileChallenge::query()->whereKey($challenge->id)->delete()) {
            throw new MobileError(410, 'challenge_expired', 'That code has been used. Sign in again to get a new one.');
        }

        return $challenge;
    }

    private function send(string $email, string $code): void
    {
        try {
            Notification::route('mail', $email)->notifyNow(new SignInCode($code, self::MINUTES));
        } catch (Throwable $e) {
            report($e);

            throw MobileError::unavailable('We could not send your code. Try again in a minute.');
        }
    }

    private function code(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function hash(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }

    private function email(MobileChallenge $challenge): string
    {
        return (string) ($challenge->user->email ?? $challenge->sign_up['email']);
    }

    /** @return array<string, mixed> */
    private function present(MobileChallenge $challenge): array
    {
        $phone = $challenge->user ? $challenge->user->phone : ($challenge->sign_up['phone'] ?? null);

        return [
            'challengeId' => $challenge->id,
            // Where the code is: "email", or "authenticator" for the person's own authenticator app.
            'channel' => $challenge->channel,
            'maskedPhone' => $phone ? $this->mask($phone) : null,
            'email' => $this->email($challenge),
            'expiresAt' => Format::moment($challenge->expires_at),
            'resendAfter' => self::RESEND_SECONDS,
        ];
    }

    private function mask(string $phone): string
    {
        $dial = collect((array) config('countries'))->pluck('dial')->filter(fn (string $d) => str_starts_with($phone, '+'.$d))->sortByDesc(fn (string $d) => strlen($d))->first() ?? '';

        return trim("+{$dial}").' ••• ••• '.substr($phone, -4);
    }
}
