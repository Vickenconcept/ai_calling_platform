<?php

namespace App\Calling\Calls;

use App\Calling\Contracts\AcceptsDialIn;
use App\Calling\Contracts\DialsIntoVoiceAgent;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Enums\CallStatus;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CampaignContact;
use App\Models\PhoneNumber;

/**
 * Takes a queued Call and dials it through the tenant's voice agent provider.
 * Provider errors bubble up to the job, which decides retry vs. give up.
 */
class CallPlacer
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly TenantContext $tenant,
        private readonly AgentPublisher $agents,
    ) {}

    /** @return bool true when the provider accepted the call */
    public function place(Call $call): bool
    {
        return $this->tenant->run($call->team_id, function () use ($call) {
            $call = Call::query()->with(['agent', 'contact', 'practiceContact'])->find($call->id);
            if (! $call || $call->status !== CallStatus::Queued->value || $call->provider_call_id) {
                return false; // already dialed or cancelled: a retried job must not dial twice
            }

            $settings = CallingSetting::forTeam($call->team_id);
            if (config('calling.kill_switch') || $settings->kill_switch) {
                $call->forceFill(['status' => CallStatus::Cancelled->value, 'error' => 'kill_switch', 'ended_at' => now()])->save();

                return false;
            }

            $agent = $call->agent;
            $voice = $this->voiceFor($call, $agent);
            $about = $call->contact ?? $call->practiceContact;
            $request = new CallRequest(
                from: (string) $call->from_number,
                to: $call->to_number,
                idempotencyKey: $call->idempotency_key,
                agentId: $agent ? $this->agents->agentIdOn($agent, $voice->key()) : null,
                variables: array_filter([
                    'greeting' => strtr((string) $agent?->fillNames((string) $agent->opening_line), [
                        '{{contact_name}}' => (string) $about?->name,
                        '{{company}}' => (string) $about?->company,
                    ]),
                    'contact_name' => $about?->name,
                    'company' => $about?->company,
                    'language' => $about?->preferred_language,
                    'caller_context' => $call->is_test ? '' : ConversationMemory::about($call->team_id, $call->contact_id, $call->id),
                ]),
                metadata: ['call_id' => $call->id, 'team_id' => $call->team_id, 'test' => $call->is_test],
                maxCallSeconds: $call->campaign?->max_call_seconds ?? 180,
            );

            $handle = $this->dial($voice, $request);

            $call->forceFill([
                'voice_provider' => $voice->key(),
                'provider_call_id' => $handle->callId,
                'status' => CallStatus::Dialing->value,
                'started_at' => now(),
            ])->save();

            return true;
        });
    }

    /**
     * The call goes through the voice service its number is connected to, whatever the admin chose later,
     * so a switch on the Services page never strands a number. The agent is made there on first use.
     */
    private function voiceFor(Call $call, ?Agent $agent): VoiceAgentProvider
    {
        $wired = PhoneNumber::withoutGlobalScopes()->where('e164', $call->from_number)->value('voice_provider');

        if ($wired) {
            try {
                return $this->registry->voiceAgentFor($call->team_id, $wired);
            } catch (ProviderNotConfigured) {
                // That service lost its keys: fall through to the one the agent uses.
            }
        }

        return $this->registry->voiceAgentFor($call->team_id, $agent?->voice_provider);
    }

    /**
     * Most calls start at the voice service, which dials out through the number's SIP trunk. A number whose
     * carrier connects calls by API is the other way round: the voice service is told about the call, then
     * the carrier rings the person and connects them.
     */
    private function dial(VoiceAgentProvider $voice, CallRequest $request): CallHandle
    {
        $number = PhoneNumber::withoutGlobalScopes()->where('e164', $request->from)->first();
        $carrier = $number ? $this->registry->telephony($number->telephony_provider, $this->registry->configFor($number->team_id, ProviderKind::Telephony, $number->telephony_provider)) : null;

        if (! $carrier instanceof DialsIntoVoiceAgent || ! $carrier->dialsIn()) {
            return $voice->startCall($request);
        }
        if (! $voice instanceof AcceptsDialIn) {
            throw new ProviderException($voice->label().' cannot take calls from this number. Choose another AI voice on the Services page.');
        }

        $target = $voice->registerCall($request);
        $carrier->dialInto($request, $target);

        return new CallHandle($target->callId);
    }

    /** Give up on a call that never reached the provider. The contact keeps its attempt and goes back to the queue. */
    public function markNeverDispatched(Call $call, string $reason): void
    {
        $call->forceFill(['status' => CallStatus::Failed->value, 'outcome' => 'failed', 'error' => mb_substr($reason, 0, 300), 'ended_at' => now()])->save();

        if ($call->campaign_contact_id && ! $call->is_test) {
            CampaignContact::withoutGlobalScopes()->whereKey($call->campaign_contact_id)->where('status', 'queued')
                ->update(['status' => 'pending', 'next_attempt_at' => now()->addMinutes(2)]);
        }
    }
}
