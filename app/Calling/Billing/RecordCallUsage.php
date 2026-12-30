<?php

namespace App\Calling\Billing;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Outbox\OutboxHandler;
use App\Models\Call;
use App\Models\UsageEntry;

/** Outbox handler: bills a finished call once (unique call_id+type makes redelivery harmless). */
class RecordCallUsage implements OutboxHandler
{
    public function handle(array $payload, ?int $teamId): void
    {
        $call = Call::withoutGlobalScopes()->find($payload['call_id'] ?? 0);
        if (! $call || ! $call->duration_seconds) {
            return;
        }
        // Inside the free trial a call costs nothing; its minutes, test calls included, count against the free ones.
        $free = app(Trial::class)->covers((int) $call->team_id, $call->created_at);
        // Outside it every call costs us money, so test calls are charged like any other. Our own workspaces pay nothing.
        $costless = $free || app(Credits::class)->isPlatformTeam((int) $call->team_id);

        $minutes = (int) ceil($call->duration_seconds / 60); // billed per started minute
        $entry = UsageEntry::withoutGlobalScopes()->firstOrCreate(
            ['call_id' => $call->id, 'type' => $free ? Trial::USAGE : 'call_minutes'],
            [
                'team_id' => $call->team_id,
                'quantity' => $minutes,
                'amount_cents' => $costless ? 0 : -$minutes * app(Plans::class)->pricePerMinute((int) $call->team_id),
                'provider_cost_cents' => (int) $call->provider_cost_cents,
                'description' => ($free ? 'Free trial call to ' : match (true) {
                    $call->is_test => 'Test call to ',
                    $call->direction === 'inbound' => 'Call from ',
                    default => 'Call to ',
                }).$call->to_number,
            ],
        );

        if ($entry->wasRecentlyCreated && $entry->amount_cents < 0) {
            app(AppAlerts::class)->creditSpent((int) $call->team_id, -$entry->amount_cents);
        }
    }
}
