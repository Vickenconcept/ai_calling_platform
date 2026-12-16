<?php

namespace App\Calling\Insights;

use App\Calling\Outbox\OutboxHandler;
use App\Jobs\AnalyseCallJob;

/** Outbox handler: reading the call happens on its own queue, so billing never waits for the AI. */
class QueueCallAnalysis implements OutboxHandler
{
    public function handle(array $payload, ?int $teamId): void
    {
        AnalyseCallJob::dispatch((int) ($payload['call_id'] ?? 0));
    }
}
