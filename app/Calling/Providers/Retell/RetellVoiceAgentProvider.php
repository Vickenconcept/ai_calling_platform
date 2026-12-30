<?php

namespace App\Calling\Providers\Retell;

use App\Calling\Contracts\AcceptsDialIn;
use App\Calling\Contracts\AnswersInboundCalls;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\DialIn;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\SipTrunk;
use App\Calling\Data\VoiceOption;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Resilience\CircuitBreaker;
use App\Calling\Resilience\GuardsProviderCalls;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Retell AI adapter. Ported in spirit from Socifusion's RetellVoiceProvider
 * (same endpoints, signature check and post-call analysis fields) but speaking
 * only the platform's neutral DTOs.
 */
class RetellVoiceAgentProvider implements AcceptsDialIn, AnswersInboundCalls, VoiceAgentProvider
{
    use GuardsProviderCalls;

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

    public function key(): string
    {
        return 'retell';
    }

    public function label(): string
    {
        return 'Retell AI';
    }

    public function capabilities(): array
    {
        return [
            // Retell language support is the hard limit on regional voices; see VoiceProfileResolver.
            'languages' => ['en-US', 'en-GB', 'en-IN', 'en-AU', 'es-ES', 'es-419', 'fr-FR', 'fr-CA', 'de-DE', 'pt-BR', 'pt-PT', 'it-IT', 'nl-NL', 'hi-IN', 'ja-JP', 'zh-CN', 'multi'],
            'recordings' => true,
            'transcripts' => true,
            'sip_import' => true,
        ];
    }

    public function configured(): bool
    {
        return filled($this->apiKey());
    }

    private function apiKey(): string
    {
        return (string) $this->config->credential('api_key', '');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config->option('base_url', 'https://api.retellai.com'), '/'))
            ->withToken($this->apiKey())
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }

    public function upsertAgent(AgentSpec $spec, ?AgentRef $existing = null): AgentRef
    {
        $tools = [[
            'type' => 'end_call',
            'name' => 'end_call',
            'description' => 'End the call politely when the conversation is finished, the person is not interested, or asks not to be called again.',
        ]];
        if (filled($spec->transferNumber)) {
            $tools[] = [
                'type' => 'transfer_call',
                'name' => 'transfer_to_human',
                'description' => 'Transfer the call to a human when the person asks for one or escalation rules apply.',
                'transfer_destination' => ['type' => 'predefined', 'number' => $spec->transferNumber],
                'transfer_option' => ['type' => 'cold_transfer'],
            ];
        }
        array_push($tools, ...$spec->tools);

        $llmBody = [
            'general_prompt' => $spec->prompt,
            'general_tools' => $tools,
            'start_speaker' => 'agent',
            // Outgoing calls pass their own greeting; an incoming call uses the default one.
            'begin_message' => filled($spec->openingLine) ? '{{greeting}}' : '',
            'default_dynamic_variables' => ['caller_context' => ''] + (filled($spec->openingLine) ? ['greeting' => (string) $spec->inboundGreeting] : []),
        ];
        $llmId = $existing?->extra['llm_id'] ?? null;

        $llm = $this->guard(fn () => $llmId
            ? $this->check($this->http()->patch('/update-retell-llm/'.$llmId, $llmBody), 'update LLM')
            : $this->check($this->http()->post('/create-retell-llm', $llmBody), 'create LLM'));
        $llmId = (string) ($llm['llm_id'] ?? $llmId);

        $agentBody = [
            'agent_name' => $spec->name,
            'response_engine' => ['type' => 'retell-llm', 'llm_id' => $llmId],
            'voice_id' => $spec->voice->voiceId ?: (string) $this->config->option('default_voice_id', 'retell-Cimo'),
            'language' => $spec->voice->language,
            'webhook_url' => $spec->webhookUrl,
            'webhook_events' => ['call_started', 'call_ended', 'call_analyzed'],
            'voice_speed' => match ($spec->speakingSpeed) {
                'slow' => 0.9,
                'fast' => 1.15,
                default => 1.0,
            },
            'end_call_after_silence_ms' => 20000,
            'max_call_duration_ms' => 15 * 60 * 1000,
            'data_storage_setting' => $spec->recordingEnabled
                ? (string) $this->config->option('storage_recording_on', 'everything')
                : (string) $this->config->option('storage_recording_off', 'everything_except_pii'),
            'post_call_analysis_data' => self::analysisFields(),
        ];

        $remote = $this->guard(fn () => $existing
            ? $this->check($this->http()->patch('/update-agent/'.$existing->agentId, $agentBody), 'update agent')
            : $this->check($this->http()->post('/create-agent', $agentBody), 'create agent'));

        return new AgentRef((string) ($remote['agent_id'] ?? $existing?->agentId), ['llm_id' => $llmId]);
    }

    /** @return list<array<string, string>> */
    public static function analysisFields(): array
    {
        return [
            ['type' => 'boolean', 'name' => 'interested', 'description' => 'The person showed genuine interest in the offer or in speaking with the team.'],
            ['type' => 'boolean', 'name' => 'opted_out', 'description' => 'The person asked to stop calls, be removed from the list, or said do not call again.'],
            ['type' => 'boolean', 'name' => 'wrong_number', 'description' => 'The number reached someone other than the intended contact.'],
            ['type' => 'boolean', 'name' => 'callback_requested', 'description' => 'The person asked to be called back later.'],
            ['type' => 'boolean', 'name' => 'appointment_requested', 'description' => 'The person agreed to or asked for a meeting or appointment.'],
            ['type' => 'number', 'name' => 'interest_score', 'description' => 'Interest from 0 (none) to 100 (ready to buy).'],
            ['type' => 'string', 'name' => 'next_action', 'description' => 'Recommended next action for the team.'],
        ];
    }

    public function deleteAgent(AgentRef $ref): void
    {
        $this->guard(function () use ($ref) {
            $r = $this->http()->delete('/delete-agent/'.$ref->agentId);
            if ($r->status() !== 404) {
                $this->check($r, 'delete agent');
            }
        });
    }

    public function listVoices(?string $language = null): array
    {
        $voices = $this->guard(fn () => $this->check($this->http()->get('/list-voices'), 'list voices'));

        return collect($voices)
            ->filter(fn ($v) => is_array($v) && isset($v['voice_id']))
            ->map(fn ($v) => new VoiceOption(
                id: (string) $v['voice_id'],
                name: (string) ($v['voice_name'] ?? $v['voice_id']),
                provider: (string) ($v['provider'] ?? ''),
                gender: (string) ($v['gender'] ?? ''),
                accent: $v['accent'] ?? null,
                language: $v['language'] ?? null,
                previewUrl: $v['preview_audio_url'] ?? null,
            ))
            ->values()
            ->all();
    }

    /**
     * Brings a public voice from another service's library (such as ElevenLabs) into this Retell account and returns
     * the id Retell knows it by. A voice already brought in under the same name is reused, so running it twice adds nothing.
     */
    public function importCommunityVoice(string $voiceProvider, string $providerVoiceId, string $name, ?string $ownerId = null): string
    {
        foreach ($this->listVoices() as $voice) {
            if ($voice->name === $name) {
                return $voice->id;
            }
        }

        $res = $this->guard(fn () => $this->check($this->http()->post('/add-community-voice', array_filter([
            'voice_provider' => $voiceProvider,
            'provider_voice_id' => $providerVoiceId,
            'voice_name' => $name,
            'public_user_id' => $ownerId,
        ])), 'add voice'));

        return (string) ($res['voice_id'] ?? throw new ProviderException('Retell did not return an id for the added voice.'));
    }

    public function importNumber(string $e164, SipTrunk $trunk, ?AgentRef $outboundAgent = null): void
    {
        $body = [
            'phone_number' => $e164,
            'termination_uri' => $trunk->terminationUri,
            'transport' => $trunk->transport,
        ];
        // A trunk that lets our addresses in without a login has neither; Retell refuses them blank.
        if (filled($trunk->username)) {
            $body['sip_trunk_auth_username'] = $trunk->username;
        }
        if (filled($trunk->password)) {
            $body['sip_trunk_auth_password'] = $trunk->password;
        }
        if ($outboundAgent) {
            $body['outbound_agents'] = [['agent_id' => $outboundAgent->agentId, 'weight' => 1]];
        }

        $this->guard(fn () => $this->check($this->http()->post('/import-phone-number', $body), 'import number'));
    }

    public function setInboundAgent(string $e164, ?AgentRef $agent): void
    {
        $this->guard(fn () => $this->check($this->http()->patch('/update-phone-number/'.$e164, [
            'inbound_agents' => $agent ? [['agent_id' => $agent->agentId, 'weight' => 1]] : null,
        ]), 'set answering agent'));
    }

    public function setInboundWebhook(string $e164, ?string $url): void
    {
        $this->guard(fn () => $this->check($this->http()->patch('/update-phone-number/'.$e164, [
            'inbound_webhook_url' => $url,
        ]), 'set incoming-call address'));
    }

    /** Retell signs this request the same way as its other webhooks. */
    public function verifyInboundRequest(array $headers, string $rawBody): bool
    {
        return $this->verifyWebhook($headers, $rawBody);
    }

    public function parseInboundRequest(array $payload): ?array
    {
        $call = $payload['call_inbound'] ?? null;
        if (($payload['event'] ?? null) !== 'call_inbound' || ! is_array($call)) {
            return null;
        }

        return ['call_id' => (string) ($call['call_id'] ?? ''), 'from' => (string) ($call['from_number'] ?? ''), 'to' => (string) ($call['to_number'] ?? '')];
    }

    public function inboundAnswer(?string $agentId, array $variables): array
    {
        $answer = array_filter([
            'override_agent_id' => $agentId,
            'dynamic_variables' => $variables ?: null,
        ], fn ($value) => $value !== null);

        // An object even when empty: that tells Retell to keep the number's own agent.
        return ['call_inbound' => $answer ?: (object) []];
    }

    public function deleteNumber(string $e164): void
    {
        $this->guard(function () use ($e164) {
            $r = $this->http()->delete('/delete-phone-number/'.$e164);
            if ($r->status() === 404 || ($r->status() === 422 && preg_match('/not found|cannot find/i', $r->body()))) {
                return;
            }
            $this->check($r, 'delete number');
        });
    }

    public function startCall(CallRequest $request): CallHandle
    {
        $body = [
            'from_number' => $request->from,
            'to_number' => $request->to,
            'override_agent_id' => $request->agentId,
            'metadata' => $request->metadata,
            'retell_llm_dynamic_variables' => array_map('strval', $request->variables),
            'honor_internal_dnc' => true,
            'idempotency_key' => preg_replace('/[^A-Za-z0-9_-]/', '-', $request->idempotencyKey),
        ];
        if ($request->maxCallSeconds !== null) {
            // Hard cap enforced by the vendor so a call can never bill past the campaign limit.
            $body['agent_override'] = ['agent' => ['max_call_duration_ms' => max(60, $request->maxCallSeconds) * 1000]];
        }

        $res = $this->guard(fn () => $this->check($this->http()->post('/v2/create-phone-call', $body), 'place call'));

        return new CallHandle((string) ($res['call_id'] ?? ''));
    }

    /** For a carrier that connects calls by API: Retell is told about the call, then the carrier dials the address. */
    public function registerCall(CallRequest $request): DialIn
    {
        $body = [
            'agent_id' => $request->agentId,
            'from_number' => $request->from,
            'to_number' => $request->to,
            'direction' => 'outbound',
            'metadata' => $request->metadata,
            'retell_llm_dynamic_variables' => array_map('strval', $request->variables),
        ];
        if ($request->maxCallSeconds !== null) {
            $body['agent_override'] = ['agent' => ['max_call_duration_ms' => max(60, $request->maxCallSeconds) * 1000]];
        }

        $res = $this->guard(fn () => $this->check($this->http()->post('/v2/register-phone-call', $body), 'register call'));
        $id = (string) ($res['call_id'] ?? '');
        if ($id === '') {
            throw new ProviderException('Retell AI did not return a call id.');
        }

        return new DialIn($id, 'sip:'.$id.'@'.$this->config->option('sip_host', 'sip.retellai.com'));
    }

    public function getCall(string $callId): CallState
    {
        $call = $this->guard(fn () => $this->check($this->http()->get('/v2/get-call/'.$callId), 'get call'));

        return self::stateFromCall($call);
    }

    public function getTranscript(string $callId): array
    {
        return $this->getCall($callId)->transcript;
    }

    public function getRecordingUrl(string $callId): ?string
    {
        return $this->getCall($callId)->recordingUrl;
    }

    public function endCall(string $callId): void
    {
        $this->guard(fn () => $this->check($this->http()->timeout(15)->send('POST', '/v2/stop-call/'.$callId), 'stop call'));
    }

    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $signature = $headers['x-retell-signature'] ?? null;
        $signature = is_array($signature) ? ($signature[0] ?? null) : $signature;

        if (! is_string($signature) || $this->apiKey() === '' || ! preg_match('/v=(\d+),d=([a-f0-9]+)/i', $signature, $m)) {
            return false;
        }

        $tolerance = (int) $this->config->option('webhook_tolerance_seconds', 300);
        if (abs((int) (microtime(true) * 1000) - (int) $m[1]) > $tolerance * 1000) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody.$m[1], $this->apiKey()), strtolower($m[2]));
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        $event = (string) ($payload['event'] ?? '');
        $call = is_array($payload['call'] ?? null) ? $payload['call'] : [];
        $callId = (string) ($call['call_id'] ?? '');

        $type = match ($event) {
            'call_started' => CallEventType::Started,
            'call_ended' => CallEventType::Ended,
            'call_analyzed' => CallEventType::Analyzed,
            default => CallEventType::Unknown,
        };

        $inbound = ($call['direction'] ?? null) === 'inbound'
            ? ['from' => (string) ($call['from_number'] ?? ''), 'to' => (string) ($call['to_number'] ?? '')]
            : null;

        return new ParsedEvent("retell:{$event}:{$callId}", $type, $callId, $payload, $callId !== '' ? self::stateFromCall($call) : null, $inbound);
    }

    /** @param  array<string, mixed>  $call */
    public static function stateFromCall(array $call): CallState
    {
        $status = match ($call['call_status'] ?? null) {
            'ongoing' => CallStatus::InProgress,
            // 'not_connected' is a call that never got through; its disconnection reason says why.
            'ended', 'not_connected' => CallStatus::Completed,
            'error' => CallStatus::Failed,
            default => CallStatus::Dialing,
        };

        $analysis = is_array($call['call_analysis'] ?? null) ? $call['call_analysis'] : [];
        $custom = is_array($analysis['custom_analysis_data'] ?? null) ? $analysis['custom_analysis_data'] : [];
        $transcript = collect($call['transcript_object'] ?? [])
            ->filter(fn ($t) => is_array($t) && isset($t['content']))
            ->map(fn ($t) => ['role' => (string) ($t['role'] ?? 'agent'), 'content' => (string) $t['content']]
                + (is_numeric($t['words'][0]['start'] ?? null) ? ['at' => (float) $t['words'][0]['start']] : []))
            ->values()
            ->all();
        $cost = $call['call_cost']['combined_cost'] ?? null;

        return new CallState(
            callId: (string) ($call['call_id'] ?? ''),
            status: $status,
            disconnectionReason: $call['disconnection_reason'] ?? null,
            durationSeconds: isset($call['duration_ms']) ? (int) round($call['duration_ms'] / 1000) : null,
            summary: $analysis['call_summary'] ?? null,
            transcript: $transcript,
            recordingUrl: $call['recording_url'] ?? null,
            analysis: $custom,
            costCents: $cost !== null ? (int) round((float) $cost) : null,
            startedAt: ! empty($call['start_timestamp']) ? Carbon::createFromTimestampMs((int) $call['start_timestamp']) : null,
            endedAt: ! empty($call['end_timestamp']) ? Carbon::createFromTimestampMs((int) $call['end_timestamp']) : null,
        );
    }
}
