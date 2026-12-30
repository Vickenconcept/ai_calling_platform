<?php

namespace App\Jobs;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Puts a new workspace's first agent live. A voice service that is down is tried again, and signing up never waits for it. */
class PublishAgentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $agentId)
    {
        $this->onQueue(config('calling.queues.voice'));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(AgentPublisher $publisher, TenantContext $tenant): void
    {
        $agent = Agent::withoutGlobalScopes()->find($this->agentId);
        if ($agent && $agent->status !== 'published') {
            $tenant->run($agent->team_id, fn () => $publisher->publish($agent));
        }
    }
}
