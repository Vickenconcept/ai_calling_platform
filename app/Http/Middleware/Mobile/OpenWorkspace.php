<?php

namespace App\Http\Middleware\Mobile;

use App\Calling\Tenancy\TenantContext;
use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the workspace in the address for this request. One the person does not belong to looks like one that does not exist. */
class OpenWorkspace
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->user()->teams()->where('teams.id', (int) $request->route('workspace'))->first();
        abort_unless($team instanceof Team, 404);

        $this->tenant->set($team->id);
        $request->attributes->set('team', $team);
        $request->route()->forgetParameter('workspace');

        try {
            return $next($request);
        } finally {
            $this->tenant->set(null);
        }
    }
}
