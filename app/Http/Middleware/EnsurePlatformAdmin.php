<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Not found rather than forbidden: others need not know the page exists.
        abort_unless((bool) $request->user()?->isPlatformAdmin(), 404);

        return $next($request);
    }
}
