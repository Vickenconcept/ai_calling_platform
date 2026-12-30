<?php

namespace App\Calling\Calls;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Inbound\InboundRouter;
use App\Calling\Support\FailureLog;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Contact;
use App\Models\PhoneNumber;
use Throwable;

/** Applies a normalised provider event to the matching call. Safe to run twice for the same event. */
class CallEventProcessor
{
    private const MISSED_UNDER_SECONDS = 5;

    public function __construct(
        private readonly OutcomeResolver $outcomes,
        private readonly CallFinalizer $finalizer,
        private readonly TenantContext $tenant,
        private readonly InboundRouter $router,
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
        // A shared number belongs to the platform; the call is recorded under whichever workspace it was matched to.
        $number = PhoneNumber::withoutGlobalScopes()->where('e164', $event->inbound['to'])
            ->when($teamId, fn ($q) => $q->where(fn ($where) => $where->where('team_id', $teamId)->orWhere('shared', true)))
            ->first();
        if (! $number) {
            return null;
        }
        $caller = $event->inbound['from'];
        $route = $this->router->remembered($event->callId) ?? $this->decide($number, $caller);
        $agent = $route['agent_id'] ? Agent::withoutGlobalScopes()->find($route['agent_id']) : null;
        if (! $agent) {
            return $this->missed($event, $number, $route, $caller);
        }

        return Call::withoutGlobalScopes()->firstOrCreate(['idempotency_key' => 'inbound-'.$event->callId], [
            'team_id' => $route['team_id'],
            'direction' => 'inbound',
            'agent_id' => $agent?->id,
            'agent_version' => $agent?->version,
            'contact_id' => $route['contact_id'] ?? Contact::withoutGlobalScopes()->where('team_id', $route['team_id'])->where('phone_e164', $caller)->value('id'),
            'telephony_provider' => $number->telephony_provider,
            'voice_provider' => $number->voice_provider,
            'provider_call_id' => $event->callId,
            'from_number' => $number->e164,
            'to_number' => mb_substr($caller ?: 'unknown', 0, 32),
            'callback_of_call_id' => $route['earlier_call_id'] ?? null,
            'status' => CallStatus::InProgress->value,
            'started_at' => now(),
        ]);
    }

    /**
     * Someone rang and no agent was there to answer. It is still written down as a missed call, so nobody is lost;
     * if even that fails the failure is logged and nothing else is affected.
     *
     * @param  array{team_id: int, agent_id: ?int, contact_id: ?int}  $route
     */
    private function missed(ParsedEvent $event, PhoneNumber $number, array $route, string $caller): ?Call
    {
        // A stranger ringing a shared line belongs to no workspace, so it is not written into anyone's history.
        $teamId = $route['team_id'] ?: $number->team_id;
        if (! $teamId || $number->shared) {
            return null;
        }

        try {
            $call = Call::withoutGlobalScopes()->firstOrCreate(['idempotency_key' => 'inbound-'.$event->callId], [
                'team_id' => $teamId,
                'direction' => 'inbound',
                'contact_id' => $route['contact_id'] ?? Contact::withoutGlobalScopes()->where('team_id', $teamId)->where('phone_e164', $caller)->value('id'),
                'telephony_provider' => $number->telephony_provider,
                'voice_provider' => $number->voice_provider,
                'provider_call_id' => $event->callId,
                'from_number' => $number->e164,
                'to_number' => mb_substr($caller ?: 'unknown', 0, 32),
                'callback_of_call_id' => $route['earlier_call_id'] ?? null,
                'status' => CallStatus::Completed->value,
                'outcome' => CallOutcome::NoAnswer->value,
                'error' => 'no_agent_to_answer',
                'started_at' => now(),
                'ended_at' => now(),
            ]);
            app(AppAlerts::class)->callEnded($call);

            return $call;
        } catch (Throwable $e) {
            FailureLog::record($e, 'Recording a missed call');

            return null;
        }
    }

    /** @return array{team_id: int, agent_id: ?int, contact_id: ?int, earlier_call_id: ?int} */
    private function decide(PhoneNumber $number, string $caller): array
    {
        $route = $this->router->route($number->e164, $caller);

        return ['team_id' => $route?->teamId ?? $number->team_id, 'agent_id' => $route?->agent?->id, 'contact_id' => $route?->contact?->id, 'earlier_call_id' => $route?->earlierCall?->id];
    }

    private function apply(Call $call, ParsedEvent $event): void
    {
        $state = $event->state;

        if ($call->status === CallStatus::Cancelled->value) {
            return;
        }
        CallTimeline::heard($call, $event);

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
            'turn_times' => $this->turnTimes($state->transcript),
            'analysis' => $state->analysis ?: null,
            'interest_score' => isset($state->analysis['interest_score']) ? (int) $state->analysis['interest_score'] : null,
        ], fn ($v) => $v !== null))->save();

        if ($event->type === CallEventType::Failed) {
            $this->finalizer->finalize($call, CallOutcome::Failed);

            return;
        }

        // An incoming call that hung up almost at once never really reached the agent: it is a missed call.
        if ($call->direction === 'inbound' && ($call->duration_seconds ?? 0) < self::MISSED_UNDER_SECONDS) {
            $this->finalizer->finalize($call, CallOutcome::NoAnswer);

            return;
        }

        $outcome = $this->outcomes->resolve($state, $event->type === CallEventType::Analyzed);
        if ($outcome === null) {
            $call->forceFill(['status' => CallStatus::Completed->value, 'ended_at' => now()])->save();

            return; // waiting for the analysis event
        }

        $this->finalizer->finalize($call, $outcome);
    }

    /**
     * When each line is spoken, or null when the service did not say it for every one of them.
     *
     * @param  list<array{role: string, content: string, at?: float|null}>  $transcript
     * @return list<float>|null
     */
    private function turnTimes(array $transcript): ?array
    {
        $times = array_filter(array_column($transcript, 'at'), is_numeric(...));

        return $times && count($times) === count($transcript) ? array_values($times) : null;
    }

    /** @param  list<array{role: string, content: string}>  $transcript */
    private function transcriptText(array $transcript): string
    {
        return collect($transcript)->map(fn ($t) => ucfirst($t['role']).': '.$t['content'])->implode("\n");
    }
}
