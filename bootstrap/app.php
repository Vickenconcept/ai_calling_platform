<?php

use App\Calling\Support\FailureLog;
use App\Http\Middleware\BlockSuspendedUsers;
use App\Http\Middleware\EnforceApiKeyScope;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetTeamUrlDefaults;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Provider webhooks: no session, no CSRF, rate limited. Signature is verified per provider.
            Route::middleware('throttle:3000,1')->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Tenant context must exist before route-model binding so {agent}, {call}... only resolve inside the tenant.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureTeamMembership::class);
        // Before the workspace is taken off the route, so a key can be checked against it.
        $middleware->prependToPriorityList(before: EnsureTeamMembership::class, prepend: EnforceApiKeyScope::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenantContext::class);

        $middleware->api(prepend: [ForceJsonResponse::class, 'throttle:api']);

        $middleware->web(append: [
            BlockSuspendedUsers::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SetTeamUrlDefaults::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Also lists it, by part of the app, on the admin's Errors page. The log still gets it.
        $exceptions->report(function (Throwable $e): void {
            FailureLog::record($e);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
