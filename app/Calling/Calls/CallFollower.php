<?php

namespace App\Calling\Calls;

use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use App\Models\Call;

/** Asks the voice service where a call has got to, so it moves on even when no report reaches us. */
class CallFollower
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly CallEventProcessor $events,
        private readonly TenantContext $tenant,
    ) {}

    public function follow(Call $call): void
    {
        // An outcome is only written once the call is fully over.
        if (! $call->provider_call_id || $call->outcome !== null) {
            return;
        }

        $this->tenant->run($call->team_id, function () use ($call) {
            try {
                $state = $this->registry->voiceAgentFor($call->team_id, $call->voice_provider)->getCall($call->provider_call_id);
            } catch (ProviderException|ProviderNotConfigured $e) {
                report($e); // Show what we already know; the next look tries again.

                return;
            }

            $type = match ($state->status) {
                CallStatus::InProgress => CallEventType::Started,
                CallStatus::Completed => $state->summary !== null || $state->analysis !== [] ? CallEventType::Analyzed : CallEventType::Ended,
                CallStatus::Failed => CallEventType::Failed,
                default => null,
            };
            if ($type) {
                $this->events->process(new ParsedEvent("poll:{$call->provider_call_id}", $type, $call->provider_call_id, [], $state));
                $call->refresh();
            }
        });
    }
}
