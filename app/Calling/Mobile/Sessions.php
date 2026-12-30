<?php

namespace App\Calling\Mobile;

use App\Models\ApiToken;
use App\Models\MobileRefreshToken;
use App\Models\MobileSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps people signed in on their phones: a short-lived access token for requests, and a refresh token that is
 * swapped for a new pair each time. A refresh token used twice may have been stolen, so it ends the session.
 */
class Sessions
{
    private const ACCESS_MINUTES = 15;

    private const REMEMBERED_DAYS = 60;

    private const FORGOTTEN_HOURS = 12;

    /** On a bad connection the answer to a swap can get lost and the phone asks again with the same token. */
    private const LOST_ANSWER_SECONDS = 60;

    /** @return array<string, mixed> */
    public function start(User $user, string $device, bool $remember): array
    {
        $session = $user->mobileSessions()->create([
            'device_name' => mb_substr($device, 0, 100), 'remembered' => $remember, 'expires_at' => $this->end($remember),
        ]);

        return $this->tokens($session) + ['user' => ['id' => (string) $user->id, 'name' => $user->name, 'email' => $user->email]];
    }

    /** @return array{accessToken: string, accessTokenExpiresAt: string|null, refreshToken: string} */
    public function refresh(string $plain): array
    {
        $tokens = DB::transaction(function () use ($plain) {
            $token = MobileRefreshToken::query()->with('session.user')->where('token', hash('sha256', $plain))->lockForUpdate()->first();
            $session = $token?->session;
            if (! $session) {
                return null;
            }
            $again = $token->used_at && $token->used_at->lt(now()->subSeconds(self::LOST_ANSWER_SECONDS));
            if ($again || $session->expires_at->isPast() || ! $session->user || $session->user->suspended_at) {
                $session->delete();

                return null;
            }
            $token->update(['used_at' => $token->used_at ?? now()]);
            $session->update(['expires_at' => $this->end($session->remembered)]);

            return $this->tokens($session);
        });

        return $tokens ?? throw new MobileError(401, 'token_invalid', 'Sign in again.');
    }

    public function stop(?string $refreshToken, ?ApiToken $access): void
    {
        $id = $access?->mobile_session_id
            ?? ($refreshToken ? MobileRefreshToken::query()->where('token', hash('sha256', $refreshToken))->value('mobile_session_id') : null);
        MobileSession::query()->find($id)?->delete();
    }

    private function end(bool $remember): CarbonInterface
    {
        return $remember ? now()->addDays(self::REMEMBERED_DAYS) : now()->addHours(self::FORGOTTEN_HOURS);
    }

    /** @return array{accessToken: string, accessTokenExpiresAt: string|null, refreshToken: string} */
    private function tokens(MobileSession $session): array
    {
        [$access, $refresh] = ['at_'.Str::random(64), 'rt_'.Str::random(64)];
        $expires = now()->addMinutes(self::ACCESS_MINUTES);
        ApiToken::query()->create([
            'user_id' => $session->user_id, 'mobile_session_id' => $session->id, 'name' => $session->device_name,
            'token' => hash('sha256', $access), 'expires_at' => $expires,
        ]);
        $session->refreshTokens()->create(['token' => hash('sha256', $refresh)]);

        return ['accessToken' => $access, 'accessTokenExpiresAt' => Format::moment($expires), 'refreshToken' => $refresh];
    }
}
