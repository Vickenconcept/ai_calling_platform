<?php

namespace App\Calling\Calls;

use App\Calling\Data\CallRequest;
use App\Calling\Enums\CallStatus;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CampaignContact;

/**
 * Takes a queued Call and dials it through the tenant's voice agent provider.
 * Provider errors bubble up to the job, which decides retry vs. give up.
 */
class CallPlacer
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly TenantContext $tenant,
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
            $voice = $this->registry->voiceAgentFor($call->team_id, $agent?->voice_provider);
            $about = $call->contact ?? $call->practiceContact;
            $request = new CallRequest(
                from: (string) $call->from_number,
                to: $call->to_number,
                idempotencyKey: $call->idempotency_key,
                agentId: $agent?->provider_agent_id,
                variables: array_filter([
                    'greeting' => strtr((string) $agent?->fillNames((string) $agent->opening_line), [
                        '{{contact_name}}' => (string) $about?->name,
                        '{{company}}' => (string) $about?->company,
                    ]),
                    'contact_name' => $about?->name,
                    'company' => $about?->company,
                    'language' => $about?->preferred_language,
                ]),
                metadata: ['call_id' => $call->id, 'team_id' => $call->team_id, 'test' => $call->is_test],
                maxCallSeconds: $call->campaign?->max_call_seconds ?? 180,
            );

            $handle = $voice->startCall($request);

            $call->forceFill([
                'voice_provider' => $voice->key(),
                'provider_call_id' => $handle->callId,
                'status' => CallStatus::Dialing->value,
                'started_at' => now(),
            ])->save();

            return true;
        });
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
