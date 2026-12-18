<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps an API key inside its own workspace, and inside "read" when it was made read-only. */
class EnforceApiKeyScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->attributes->get('api_token') ?? ApiToken::findValid($request->bearerToken());

        if ($token instanceof ApiToken && $token->isKey()) {
            abort_if($request->routeIs('api.logout', 'api.verification'), 403, 'An API key cannot do that.');
            abort_if($token->read_only && ! $request->isMethodSafe(), 403, 'This API key is read-only.');

            $workspace = $request->route('current_team');
            $workspace = $workspace instanceof Team ? $workspace->slug : $workspace;
            abort_if($workspace !== null && $workspace !== $token->team?->slug, 403, 'This API key belongs to another workspace.');
        }

        return $next($request);
    }
}
