<?php

namespace App\Calling\Calls;

use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Contact;
use App\Models\PhoneNumber;

/** Applies a normalised provider event to the matching call. Safe to run twice for the same event. */
class CallEventProcessor
{
    public function __construct(
        private readonly OutcomeResolver $outcomes,
        private readonly CallFinalizer $finalizer,
        private readonly TenantContext $tenant,
    ) {}

    /** @param  int|null  $teamId  set when the event arrived on one workspace's own webhook address */
    public function process(ParsedEvent $event, ?int $teamId = null): void
    {
        $call = Call::withoutGlobalScopes()->where('provider_call_id', $event->callId)->first()
            ?? $this->incoming($event, $teamId);
        if (! $call) {
            return; // not ours (or the call row is not written yet; the inbox row keeps it for a retry)
        }

        $this->tenant->run($call->team_id, fn () => $this->apply($call, $event));
    }

    /** The first we hear of an incoming call is the event itself, so it is recorded here. */
    private function incoming(ParsedEvent $event, ?int $teamId): ?Call
    {
        if (! $event->inbound || $event->callId === '') {
            return null;
        }
        $number = PhoneNumber::withoutGlobalScopes()->where('e164', $event->inbound['to'])->whereNotNull('inbound_agent_id')
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId))
            ->first();
        if (! $number) {
            return null;
        }
        $agent = Agent::withoutGlobalScopes()->find($number->inbound_agent_id);
        $caller = $event->inbound['from'];

        return Call::withoutGlobalScopes()->firstOrCreate(['idempotency_key' => 'inbound-'.$event->callId], [
            'team_id' => $number->team_id,
            'direction' => 'inbound',
            'agent_id' => $agent?->id,
            'agent_version' => $agent?->version,
            'contact_id' => Contact::withoutGlobalScopes()->where('team_id', $number->team_id)->where('phone_e164', $caller)->value('id'),
            'telephony_provider' => $number->telephony_provider,
            'voice_provider' => $number->voice_provider,
            'provider_call_id' => $event->callId,
            'from_number' => $number->e164,
            'to_number' => mb_substr($caller ?: 'unknown', 0, 32),
            'status' => CallStatus::InProgress->value,
            'started_at' => now(),
        ]);
    }

    private function apply(Call $call, ParsedEvent $event): void
    {
        $state = $event->state;

        if ($call->status === CallStatus::Cancelled->value) {
            return;
        }

        if ($event->type === CallEventType::Started) {
            if (! in_array($call->status, [CallStatus::Completed->value, CallStatus::Failed->value], true)) {
                $call->forceFill(['status' => CallStatus::InProgress->value, 'started_at' => $call->started_at ?? now()])->save();
            }

            return;
        }

        if (! in_array($event->type, [CallEventType::Ended, CallEventType::Analyzed, CallEventType::Failed], true) || ! $state) {
            return;
        }

        $call->forceFill(array_filter([
            'disconnection_reason' => $state->disconnectionReason,
            'duration_seconds' => $state->durationSeconds,
            'summary' => $state->summary,
            'recording_url' => $state->recordingUrl,
            'provider_cost_cents' => $state->costCents,
            'transcript' => $state->transcript ? $this->transcriptText($state->transcript) : null,
            'analysis' => $state->analysis ?: null,
            'interest_score' => isset($state->analysis['interest_score']) ? (int) $state->analysis['interest_score'] : null,
        ], fn ($v) => $v !== null))->save();

        if ($event->type === CallEventType::Failed) {
            $this->finalizer->finalize($call, CallOutcome::Failed);

            return;
        }

        $outcome = $this->outcomes->resolve($state, $event->type === CallEventType::Analyzed);
        if ($outcome === null) {
            $call->forceFill(['status' => CallStatus::Completed->value, 'ended_at' => now()])->save();

            return; // waiting for the analysis event
        }

        $this->finalizer->finalize($call, $outcome);
    }

    /** @param  list<array{role: string, content: string}>  $transcript */
    private function transcriptText(array $transcript): string
    {
        return collect($transcript)->map(fn ($t) => ucfirst($t['role']).': '.$t['content'])->implode("\n");
    }
}
