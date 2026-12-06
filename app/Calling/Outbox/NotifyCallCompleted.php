<?php

namespace App\Calling\Outbox;

use Illuminate\Support\Facades\Log;

/** Placeholder notification hook (email/Slack/webhook to the tenant). Failing here never affects billing. */
class NotifyCallCompleted implements OutboxHandler
{
    public function handle(array $payload, ?int $teamId): void
    {
        Log::info('call.completed notification', ['team_id' => $teamId, 'call_id' => $payload['call_id'] ?? null, 'outcome' => $payload['outcome'] ?? null]);
    }
}
