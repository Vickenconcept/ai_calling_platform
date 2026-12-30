<?php

namespace App\Calling\Outbox;

use App\Calling\Alerts\AppAlerts;
use App\Models\Call;

/** Outbox handler: tells the team's phones about a missed call or one that needs a person. Failing here never affects billing. */
class NotifyCallCompleted implements OutboxHandler
{
    public function __construct(private readonly AppAlerts $alerts) {}

    public function handle(array $payload, ?int $teamId): void
    {
        $call = Call::withoutGlobalScopes()->find($payload['call_id'] ?? 0);
        if ($call) {
            $this->alerts->callEnded($call);
        }
    }
}
