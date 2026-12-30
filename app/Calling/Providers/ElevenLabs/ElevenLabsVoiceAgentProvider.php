<?php

namespace App\Calling\Providers\ElevenLabs;

use App\Calling\Contracts\AnswersInboundCalls;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\SipTrunk;
use App\Calling\Data\VoiceOption;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Resilience\CircuitBreaker;
use App\Calling\Resilience\GuardsProviderCalls;
use App\Calling\Support\PlatformSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * ElevenLabs conversational agents. Numbers are reached over SIP like Retell's: the carrier's trunk is
 * imported into ElevenLabs, and calls go out through it. Reports come back on one workspace webhook
 * that is set up once in the ElevenLabs dashboard.
 */
class ElevenLabsVoiceAgentProvider implements AnswersInboundCalls, VoiceAgentProvider
{
    use GuardsProviderCalls;

    /** Languages the usual fast model cannot speak, and the model that can. */
    private const MODEL_FOR = ['ha' => 'eleven_v3_conversational', 'sw' => 'eleven_v3_conversational', 'yo' => 'eleven_v4', 'ig' => 'eleven_v4'];

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

    public function key(): string
    {
        return 'elevenlabs';
    }

    public function label(): string
    {
        return 'ElevenLabs';
    }

    public function capabilities(): array
    {
        return [
            'languages' => ['en-US', 'en-GB', 'en-IN', 'en-AU', 'es-ES', 'es-419', 'fr-FR', 'fr-CA', 'de-DE', 'pt-BR', 'pt-PT', 'it-IT', 'nl-NL', 'hi-IN', 'ja-JP', 'zh-CN', 'multi'],
            'recordings' => false,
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
        return Http::baseUrl(rtrim((string) $this->config->option('base_url', 'https://api.elevenlabs.io'), '/'))
            ->withHeaders(['xi-api-key' => $this->apiKey()])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    public function upsertAgent(AgentSpec $spec, ?AgentRef $existing = null): AgentRef
    {
        $tools = ['end_call' => [
            'name' => 'end_call',
            'description' => 'End the call politely when the conversation is finished, the person is not interested, or asks not to be called again.',
            'params' => ['system_tool_type' => 'end_call'],
        ]];

        $body = [
            'name' => $spec->name,
            'conversation_config' => [
                'agent' => [
                    // Outgoing calls pass their own greeting; an incoming call uses the default one.
                    'first_message' => filled($spec->openingLine) ? '{{greeting}}' : '',
                    'language' => self::language($spec->voice->language),
                    'dynamic_variables' => ['dynamic_variable_placeholders' => ['greeting' => (string) $spec->inboundGreeting, 'caller_context' => '']],
                    'prompt' => ['prompt' => $spec->prompt, 'built_in_tools' => $tools],
                ],
                'tts' => array_filter([
                    'voice_id' => $spec->voice->voiceId ?: (string) $this->config->option('default_voice_id', 'cjVigY5qzO86Huf0OWal'),
                    'speed' => match ($spec->speakingSpeed) {
                        'slow' => 0.9,
                        'fast' => 1.15,
                        default => 1.0,
                    },
                ]),
                'conversation' => ['max_duration_seconds' => 15 * 60],
                'turn' => [
                    'silence_end_call_timeout' => (int) $this->config->option('silence_end_call_seconds', 20),
                    'turn_eagerness' => in_array($eagerness = (string) $this->config->option('turn_eagerness', 'normal'), ['patient', 'normal', 'eager'], true) ? $eagerness : 'normal',
                    // Starts thinking of the answer while the caller is still finishing, so there are fewer silent gaps.
                    'speculative_turn' => true,
                ],
            ],
            'platform_settings' => ['data_collection' => self::dataCollection()] + $this->inboundSettings(),
        ];

        $language = self::language($spec->voice->language);
        if ($spec->voice->voiceId) {
            $this->ensureVoice($spec->voice->voiceId);
        }
        if (isset(self::MODEL_FOR[$language])) {
            $body['conversation_config']['tts']['model_id'] = self::MODEL_FOR[$language];
        }

        $send = fn (array $payload) => $this->guard(fn () => $existing
            ? $this->check($this->http()->patch('/v1/convai/agents/'.$existing->agentId, $payload), 'update agent')
            : $this->check($this->http()->post('/v1/convai/agents/create', $payload), 'create agent'));

        try {
            $remote = $send($body);
        } catch (ProviderException $e) {
            if (! isset(self::MODEL_FOR[$language])) {
                throw $e;
            }
            // ElevenLabs would not take this language: the agent still works, in English, instead of not at all.
            report($e);
            $body['conversation_config']['agent']['language'] = 'en';
            unset($body['conversation_config']['tts']['model_id']);
            $remote = $send($body);
        }

        return new AgentRef((string) ($remote['agent_id'] ?? $existing?->agentId));
    }

    /** A voice from ElevenLabs's public library has to be in our account before an agent can use it. */
    private function ensureVoice(string $voiceId): void
    {
        $owner = config('voice_profiles.elevenlabs_library')[$voiceId] ?? collect(PlatformSettings::customVoices())->firstWhere('eleven_id', $voiceId)['owner'] ?? null;
        if (! $owner) {
            return;
        }

        rescue(function () use ($voiceId, $owner) {
            $have = Cache::remember('calling:elevenlabs:voices', 300, fn () => collect($this->check($this->http()->get('/v1/voices'), 'list voices')['voices'] ?? [])->pluck('voice_id')->all());
            if (! in_array($voiceId, $have, true)) {
                $this->check($this->http()->post("/v1/voices/add/{$owner}/{$voiceId}", ['new_name' => 'Calling '.substr($voiceId, 0, 6)]), 'add voice');
                Cache::forget('calling:elevenlabs:voices');
            }
        });
    }

    /** ElevenLabs takes a plain language code. */
    private static function language(?string $code): string
    {
        $base = strtolower(substr((string) $code, 0, 2));

        return preg_match('/^[a-z]{2}$/', $base) ? $base : 'en';
    }

    /** @return array<string, array{type: string, description: string}> the same answers the other voices give */
    public static function dataCollection(): array
    {
        $fields = [];
        foreach (RetellVoiceAgentProvider::analysisFields() as $field) {
            $fields[$field['name']] = ['type' => $field['type'] === 'number' ? 'number' : $field['type'], 'description' => $field['description']];
        }

        return $fields;
    }

    public function deleteAgent(AgentRef $ref): void
    {
        $this->guard(function () use ($ref) {
            $r = $this->http()->delete('/v1/convai/agents/'.$ref->agentId);
            if ($r->status() !== 404) {
                $this->check($r, 'delete agent');
            }
        });
    }

    public function listVoices(?string $language = null): array
    {
        $res = $this->guard(fn () => $this->check($this->http()->get('/v1/voices'), 'list voices'));

        return collect($res['voices'] ?? [])
            ->filter(fn ($v) => is_array($v) && isset($v['voice_id']))
            ->map(fn ($v) => new VoiceOption(
                id: (string) $v['voice_id'],
                name: (string) ($v['name'] ?? $v['voice_id']),
                provider: 'elevenlabs',
                gender: (string) ($v['labels']['gender'] ?? ''),
                accent: $v['labels']['accent'] ?? null,
                language: $v['labels']['language'] ?? null,
                previewUrl: $v['preview_url'] ?? null,
            ))
            ->values()->all();
    }

    /**
     * Voices anyone can use from ElevenLabs's public library, for the admin to pick from.
     *
     * @return list<array{voice_id: string, owner: string, name: string, gender: string, accent: string, description: string, preview_url: ?string}>
     */
    public function searchLibraryVoices(string $query, ?string $gender = null): array
    {
        $res = $this->guard(fn () => $this->check($this->http()->get('/v1/shared-voices', array_filter([
            'search' => $query,
            'gender' => $gender,
            'page_size' => 12,
        ], fn ($v) => filled($v))), 'search voices'));

        return collect($res['voices'] ?? [])
            ->filter(fn ($v) => is_array($v) && isset($v['voice_id'], $v['public_owner_id']))
            ->map(fn ($v) => [
                'voice_id' => (string) $v['voice_id'],
                'owner' => (string) $v['public_owner_id'],
                'name' => (string) ($v['name'] ?? $v['voice_id']),
                'gender' => (string) ($v['gender'] ?? ''),
                'accent' => trim(($v['accent'] ?? '').' '.($v['language'] ?? '')),
                'description' => (string) ($v['descriptive'] ?? $v['description'] ?? ''),
                'preview_url' => $v['preview_url'] ?? null,
            ])
            ->values()->all();
    }

    public function importNumber(string $e164, SipTrunk $trunk, ?AgentRef $outboundAgent = null): void
    {
        $outbound = array_filter([
            'address' => preg_replace('/^sips?:/i', '', $trunk->terminationUri),
            'transport' => strtolower($trunk->transport) ?: 'auto',
            'credentials' => filled($trunk->username) ? ['username' => $trunk->username, 'password' => $trunk->password] : null,
        ], fn ($v) => $v !== null);
        $inbound = filled($trunk->username) ? ['credentials' => ['username' => $trunk->username, 'password' => $trunk->password]] : null;

        $res = $this->guard(fn () => $this->check($this->http()->post('/v1/convai/phone-numbers', array_filter([
            'provider' => 'sip_trunk',
            'phone_number' => $e164,
            'label' => $e164,
            'agent_id' => $outboundAgent?->agentId,
            'outbound_trunk_config' => $outbound,
            'inbound_trunk_config' => $inbound,
        ], fn ($v) => $v !== null)), 'import number'));

        if (filled($res['phone_number_id'] ?? null)) {
            Cache::put($this->numberKey($e164), (string) $res['phone_number_id'], now()->addDay());
        }
    }

    /**
     * Where ElevenLabs asks, as a call arrives, what to tell the agent about the caller. It is set on each agent,
     * and only once the address and the secret that proves a request is ours are both known: an agent told to
     * ask a webhook that cannot answer would not start its calls.
     *
     * @return array<string, mixed>
     */
    private function inboundSettings(): array
    {
        $base = rtrim((string) config('calling.webhook_base_url'), '/');
        $secret = (string) $this->config->credential('inbound_secret', '');
        if ($base === '' || $secret === '') {
            return [];
        }

        return [
            'overrides' => ['enable_conversation_initiation_client_data_from_webhook' => true],
            'workspace_overrides' => ['conversation_initiation_client_data_webhook' => [
                'url' => $base.'/webhooks/voice/elevenlabs/inbound',
                'request_headers' => ['X-Inbound-Secret' => $secret],
            ]],
        ];
    }

    public function verifyInboundRequest(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $sent = $headers['x-inbound-secret'] ?? null;
        $sent = is_array($sent) ? ($sent[0] ?? null) : $sent;
        $secret = (string) $this->config->credential('inbound_secret', '');

        return $secret !== '' && is_string($sent) && hash_equals($secret, $sent);
    }

    public function parseInboundRequest(array $payload): ?array
    {
        $to = (string) ($payload['called_number'] ?? '');
        if ($to === '') {
            return null;
        }

        return [
            // The reports that follow name the conversation, so that is how this call is remembered.
            'call_id' => (string) ($payload['conversation_id'] ?? $payload['call_sid'] ?? $payload['call_id'] ?? ''),
            'from' => (string) ($payload['caller_id'] ?? ''),
            'to' => $to,
        ];
    }

    public function inboundAnswer(?string $agentId, array $variables): array
    {
        // ElevenLabs answers with the number's agent; it asks for every variable the agent uses, so the empty ones are sent too.
        return [
            'type' => 'conversation_initiation_client_data',
            'dynamic_variables' => array_map('strval', $variables + ['caller_context' => '']),
        ];
    }

    /** The address is kept on each agent, so there is nothing to set per number. */
    public function setInboundWebhook(string $e164, ?string $url): void {}

    public function setInboundAgent(string $e164, ?AgentRef $agent): void
    {
        $id = $this->numberId($e164);
        $this->guard(fn () => $this->check($this->http()->patch('/v1/convai/phone-numbers/'.$id, ['agent_id' => $agent?->agentId]), 'set answering agent'));
    }

    public function deleteNumber(string $e164): void
    {
        $id = $this->numberId($e164, false);
        if ($id === null) {
            return;
        }
        $this->guard(function () use ($id) {
            $r = $this->http()->delete('/v1/convai/phone-numbers/'.$id);
            if ($r->status() !== 404) {
                $this->check($r, 'delete number');
            }
        });
        Cache::forget($this->numberKey($e164));
    }

    private function numberKey(string $e164): string
    {
        return 'calling:elevenlabs:number:'.$e164;
    }

    /** ElevenLabs works with its own id for an imported number; this finds it from the number. */
    private function numberId(string $e164, bool $required = true): ?string
    {
        $id = Cache::get($this->numberKey($e164));
        if ($id) {
            return $id;
        }

        $list = $this->guard(fn () => $this->check($this->http()->get('/v1/convai/phone-numbers'), 'list numbers'));
        $found = collect($list)->first(fn ($n) => is_array($n) && ($n['phone_number'] ?? null) === $e164);
        $id = filled($found['phone_number_id'] ?? null) ? (string) $found['phone_number_id'] : null;
        if ($id === null && $required) {
            throw new ProviderException("ElevenLabs does not have {$e164} yet.");
        }
        if ($id !== null) {
            Cache::put($this->numberKey($e164), $id, now()->addDay());
        }

        return $id;
    }

    public function startCall(CallRequest $request): CallHandle
    {
        $res = $this->guard(fn () => $this->check($this->http()->post('/v1/convai/sip-trunk/outbound-call', [
            'agent_id' => $request->agentId,
            'agent_phone_number_id' => $this->numberId($request->from),
            'to_number' => $request->to,
            // Returns once the call is on its way; busy and no answer come back on the webhook.
            'async' => true,
            'conversation_initiation_client_data' => ['dynamic_variables' => array_map('strval', $request->variables)],
        ]), 'place call'));

        if (($res['success'] ?? true) === false || blank($res['conversation_id'] ?? null)) {
            throw new ProviderException('ElevenLabs could not place the call: '.($res['message'] ?? 'no reason given'));
        }

        return new CallHandle((string) $res['conversation_id']);
    }

    public function getCall(string $callId): CallState
    {
        return self::stateFromConversation($this->guard(fn () => $this->check($this->http()->get('/v1/convai/conversations/'.$callId), 'get call')) + ['conversation_id' => $callId]);
    }

    public function getTranscript(string $callId): array
    {
        return $this->getCall($callId)->transcript;
    }

    public function getRecordingUrl(string $callId): ?string
    {
        return null;
    }

    public function endCall(string $callId): void
    {
        // ElevenLabs has no way to hang up from outside; the agent's call limit ends it.
    }

    /**
     * The signature header looks like "t=<unix time>,v0=<hash>"; the hash is HMAC-SHA256 of
     * "<time>.<body>" with the webhook's secret.
     */
    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $header = $headers['elevenlabs-signature'] ?? null;
        $header = is_array($header) ? ($header[0] ?? null) : $header;
        $secret = (string) $this->config->credential('webhook_secret', '');

        if (! is_string($header) || $secret === '' || ! preg_match('/t=(\d+)/', $header, $t) || ! preg_match('/v0=([a-f0-9]+)/i', $header, $v)) {
            return false;
        }
        if (abs(time() - (int) $t[1]) > (int) $this->config->option('webhook_tolerance_seconds', 1800)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $t[1].'.'.$rawBody, $secret), strtolower($v[1]));
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        $type = (string) ($payload['type'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $callId = (string) ($data['conversation_id'] ?? '');

        if ($type === 'post_call_transcription') {
            return new ParsedEvent("elevenlabs:report:{$callId}", CallEventType::Analyzed, $callId, $payload, self::stateFromConversation($data));
        }

        if ($type === 'call_initiation_failure') {
            $reason = match ($data['failure_reason'] ?? null) {
                'busy' => 'dial_busy',
                'no-answer' => 'dial_no_answer',
                default => 'dial_failed',
            };

            return new ParsedEvent("elevenlabs:failed:{$callId}", CallEventType::Ended, $callId, $payload, new CallState(
                callId: $callId, status: CallStatus::Completed, disconnectionReason: $reason, durationSeconds: 0,
            ));
        }

        return new ParsedEvent("elevenlabs:{$type}:{$callId}", CallEventType::Unknown, $callId, $payload);
    }

    /** @param  array<string, mixed>  $conversation */
    public static function stateFromConversation(array $conversation): CallState
    {
        $status = match ($conversation['status'] ?? null) {
            'done' => CallStatus::Completed,
            'failed' => CallStatus::Failed,
            'in-progress', 'processing' => CallStatus::InProgress,
            default => CallStatus::Dialing,
        };
        $meta = is_array($conversation['metadata'] ?? null) ? $conversation['metadata'] : [];
        $analysis = is_array($conversation['analysis'] ?? null) ? $conversation['analysis'] : [];
        $seconds = isset($meta['call_duration_secs']) ? (int) $meta['call_duration_secs'] : null;

        $transcript = collect($conversation['transcript'] ?? [])
            ->filter(fn ($t) => is_array($t) && filled($t['message'] ?? null))
            ->map(fn ($t) => ['role' => ($t['role'] ?? 'agent') === 'user' ? 'user' : 'agent', 'content' => (string) $t['message']]
                + (is_numeric($t['time_in_call_secs'] ?? null) ? ['at' => (float) $t['time_in_call_secs']] : []))
            ->values()->all();
        $answers = collect($analysis['data_collection_results'] ?? [])
            ->filter(fn ($r) => is_array($r) && array_key_exists('value', $r))
            ->map(fn ($r) => $r['value'])->all();

        // Nobody spoke: the call was never answered.
        $reason = match (true) {
            $status === CallStatus::Failed => 'dial_failed',
            $transcript === [] || ! collect($transcript)->contains(fn ($t) => $t['role'] === 'user') => 'dial_no_answer',
            str_contains(strtolower((string) ($meta['termination_reason'] ?? '')), 'user') => 'user_hangup',
            default => 'agent_hangup',
        };

        return new CallState(
            callId: (string) ($conversation['conversation_id'] ?? ''),
            status: $status,
            disconnectionReason: $reason,
            durationSeconds: $seconds,
            summary: filled($analysis['transcript_summary'] ?? null) ? (string) $analysis['transcript_summary'] : null,
            transcript: $transcript,
            analysis: $answers,
            costCents: null,
        );
    }
}
