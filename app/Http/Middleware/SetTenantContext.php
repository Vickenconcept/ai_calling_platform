<?php

namespace App\Http\Middleware;

use App\Calling\Tenancy\TenantContext;
use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Runs after EnsureTeamMembership: binds the team in the URL as the tenant for this request. */
class SetTenantContext
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('current_team');
        if (is_string($team)) {
            $team = Team::where('slug', $team)->first();
        }
        abort_unless($team instanceof Team, 404);

        $this->tenant->set($team->id);
        $request->attributes->set('team', $team);
        // Controllers take only their own bindings (agent, call, ...): the workspace slug is not a method argument.
        $request->route()->forgetParameter('current_team');

        try {
            return $next($request);
        } finally {
            $this->tenant->set(null);
        }
    }
}
