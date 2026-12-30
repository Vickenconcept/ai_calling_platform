<?php

namespace App\Http\Middleware\Mobile;

use App\Calling\Mobile\MobileError;
use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Only a phone's own token opens the phone's API. Customers' API keys belong to /api/v1. */
class AuthenticatePhone
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::query()->with('user')->where('token', hash('sha256', $plain))->whereNotNull('mobile_session_id')->first() : null;
        if (! $token || ! $token->user || $token->user->suspended_at) {
            throw new MobileError(401, 'token_invalid', 'Sign in again.');
        }
        if ($token->expires_at?->isPast()) {
            throw new MobileError(401, 'token_expired', 'Your sign-in ran out.');
        }

        $request->attributes->set('api_token', $token);
        Auth::shouldUse('api');
        Auth::guard('api')->setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}
