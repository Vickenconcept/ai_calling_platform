<?php

namespace App\Calling\Calls;

use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Voice\VoiceProfileResolver;
use App\Models\Agent;
use App\Models\CallingSetting;

/** Pushes an agent definition to the tenant's voice provider and records the version. */
class AgentPublisher
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly VoiceProfileResolver $voices,
        private readonly PromptBuilder $prompts,
    ) {}

    /** @return list<string> voice warnings to show the user (approximate or unsupported accents) */
    public function publish(Agent $agent): array
    {
        $provider = $this->registry->voiceAgentFor($agent->team_id, $agent->voice_provider);
        $voice = $this->voices->resolve($agent->voice_profile_id, $provider->key(), $agent->fallback_language);
        $note = $voice->profileId !== '' && $agent->voice_profile_id
            ? 'Speak in the language and register of the chosen regional voice profile ('.$voice->profileId.'); mirror the caller if they switch language.'
            : null;
        $prompt = $this->prompts->build($agent, $note);

        $existing = $agent->provider_agent_id ? new AgentRef($agent->provider_agent_id, (array) $agent->provider_refs) : null;
        $webhookBase = rtrim((string) config('calling.webhook_base_url'), '/');

        $ref = $provider->upsertAgent(new AgentSpec(
            name: $agent->name,
            prompt: $prompt,
            voice: $voice,
            openingLine: $agent->opening_line,
            // A receptionist is written to answer; other opening lines assume we did the calling.
            inboundGreeting: $agent->use_case === 'receptionist' && $agent->opening_line
                ? $agent->fillNames($agent->opening_line)
                : "Hello, thank you for calling {$agent->business_name}. This is {$agent->name}. How can I help you?",
            speakingSpeed: $agent->speaking_speed,
            transferNumber: $agent->transfer_number,
            webhookUrl: $webhookBase !== '' ? $webhookBase.'/webhooks/voice/'.$provider->key() : null,
            recordingEnabled: (bool) CallingSetting::forTeam($agent->team_id)->recording_enabled,
        ), $existing);

        $version = $agent->version + 1;
        $agent->versions()->create(['team_id' => $agent->team_id, 'version' => $version, 'prompt' => $prompt, 'snapshot' => $agent->only(['name', 'business_name', 'objective', 'voice_profile_id', 'opening_line', 'knowledge'])]);
        $agent->forceFill([
            'status' => 'published', 'version' => $version, 'voice_provider' => $provider->key(),
            'provider_agent_id' => $ref->agentId, 'provider_refs' => $ref->extra, 'published_at' => now(),
        ])->save();

        return $voice->warnings;
    }
}
