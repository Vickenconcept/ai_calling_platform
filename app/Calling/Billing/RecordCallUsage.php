<?php

namespace App\Calling\Billing;

use App\Calling\Outbox\OutboxHandler;
use App\Models\Call;
use App\Models\UsageEntry;

/** Outbox handler: bills a finished call once (unique call_id+type makes redelivery harmless). */
class RecordCallUsage implements OutboxHandler
{
    public function handle(array $payload, ?int $teamId): void
    {
        $call = Call::withoutGlobalScopes()->find($payload['call_id'] ?? 0);
        if (! $call || $call->is_test || ! $call->duration_seconds) {
            return;
        }

        $minutes = (int) ceil($call->duration_seconds / 60); // billed per started minute
        UsageEntry::withoutGlobalScopes()->firstOrCreate(
            ['call_id' => $call->id, 'type' => 'call_minutes'],
            [
                'team_id' => $call->team_id,
                'quantity' => $minutes,
                'amount_cents' => -$minutes * (int) config('calling.billing.price_cents_per_minute'),
                'provider_cost_cents' => (int) $call->provider_cost_cents,
                'description' => "Call to {$call->to_number}",
            ],
        );
    }
}
