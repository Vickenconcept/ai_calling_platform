<?php

namespace App\Calling\Calls;

use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\ResolvedVoice;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Voice\VoiceProfileResolver;
use App\Models\Agent;
use App\Models\CallingSetting;
use Illuminate\Support\Arr;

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
        [$spec, $prompt] = $this->build($agent, $provider);

        $existing = $agent->provider_agent_id ? new AgentRef($agent->provider_agent_id, Arr::except((array) $agent->provider_refs, ['voices'])) : null;
        $ref = $provider->upsertAgent($spec, $existing);

        $version = $agent->version + 1;
        $agent->versions()->create(['team_id' => $agent->team_id, 'version' => $version, 'prompt' => $prompt, 'snapshot' => $agent->only(['name', 'business_name', 'objective', 'voice_profile_id', 'opening_line', 'knowledge'])]);
        $copies = (array) (((array) $agent->provider_refs)['voices'] ?? []);
        $agent->forceFill([
            'status' => 'published', 'version' => $version, 'voice_provider' => $provider->key(),
            'provider_agent_id' => $ref->agentId, 'provider_refs' => $ref->extra + array_filter(['voices' => $copies]), 'published_at' => now(),
        ])->save();

        // Copies kept for other voice services follow the edit, so each stays as good as this one.
        foreach (array_keys($copies) as $other) {
            if ($other !== $provider->key()) {
                rescue(fn () => $this->copyOn($agent, $this->registry->voiceAgentFor($agent->team_id, $other)));
            }
        }

        return $this->voices->best($agent->voice_profile_id, $this->registry->usableVoiceServices(), $agent->fallback_language)->warnings;
    }

    /**
     * The agent's id at the voice service a call goes through. The call follows the number it is made from,
     * so an agent that lives at another service is published there once, quietly, and kept up to date.
     */
    public function agentIdOn(Agent $agent, string $voiceKey): ?string
    {
        if ($agent->voice_provider === null || $agent->voice_provider === $voiceKey) {
            return $agent->provider_agent_id;
        }

        $copy = ((array) $agent->provider_refs)['voices'][$voiceKey] ?? null;
        if (is_array($copy) && filled($copy['id'] ?? null)) {
            return $copy['id'];
        }

        return $this->copyOn($agent, $this->registry->voiceAgentFor($agent->team_id, $voiceKey))->agentId;
    }

    private function copyOn(Agent $agent, VoiceAgentProvider $provider): AgentRef
    {
        [$spec] = $this->build($agent, $provider);
        $refs = (array) $agent->provider_refs;
        $known = $refs['voices'][$provider->key()] ?? null;
        $ref = $provider->upsertAgent($spec, is_array($known) && filled($known['id'] ?? null) ? new AgentRef($known['id'], (array) ($known['extra'] ?? [])) : null);

        $refs['voices'][$provider->key()] = ['id' => $ref->agentId, 'extra' => $ref->extra];
        $agent->forceFill(['provider_refs' => $refs])->save();

        return $ref;
    }

    /** @return array{0: AgentSpec, 1: string, 2: ResolvedVoice} */
    private function build(Agent $agent, VoiceAgentProvider $provider): array
    {
        $voice = $this->voices->resolve($agent->voice_profile_id, $provider->key(), $agent->fallback_language);
        $note = $voice->profileId !== '' && $agent->voice_profile_id
            ? 'Speak in the language and register of the chosen regional voice profile ('.$voice->profileId.'); mirror the caller if they switch language.'
            : null;
        $prompt = $this->prompts->build($agent, $note);
        $webhookBase = rtrim((string) config('calling.webhook_base_url'), '/');

        return [new AgentSpec(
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
        ), $prompt, $voice];
    }
}
