<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends a new account to the setup wizard before anything else. */
class RequireSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->attributes->get('team');

        if ($request->isMethod('GET') && ! $request->expectsJson() && $team?->needs_setup && ! $request->routeIs('onboarding.*')) {
            return to_route('onboarding.show', ['current_team' => $team->slug]);
        }

        return $next($request);
    }
}
