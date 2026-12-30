<?php

namespace App\Http\Middleware\Mobile;

use App\Calling\Mobile\MobileError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAppVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $minimum = config('calling.mobile.minimum_version')[$request->header('X-Platform')] ?? null;
        $version = $request->header('X-App-Version');
        if ($minimum && $version && version_compare($version, $minimum, '<')) {
            throw new MobileError(426, 'update_required', 'Update the app to go on.');
        }

        return $next($request);
    }
}
