<?php

namespace App\Jobs;

use App\Calling\Insights\CallAnalysis;
use App\Calling\Tenancy\TenantContext;
use App\Models\Call;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyseCallJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 90;

    public int $uniqueFor = 900;

    public function __construct(public int $callId)
    {
        $this->onQueue(config('calling.queues.analysis'));
    }

    public function uniqueId(): string
    {
        return (string) $this->callId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(CallAnalysis $analysis, TenantContext $tenant): void
    {
        $call = Call::withoutGlobalScopes()->find($this->callId);
        if ($call) {
            $tenant->run($call->team_id, fn () => $analysis->analyse($call));
        }
    }
}
