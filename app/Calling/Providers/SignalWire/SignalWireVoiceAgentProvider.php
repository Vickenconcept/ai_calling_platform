<?php

namespace App\Calling\Providers\SignalWire;

use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Resilience\CircuitBreaker;
use App\Calling\Resilience\GuardsProviderCalls;
use App\Models\Agent;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * SignalWire's own AI agent: the speech, the language model and the voice all run on the call
 * itself, so there is nothing to create on their side. An "agent" here is the instructions we
 * keep (in the agent's provider_refs); each outgoing call sends them along with the call.
 * Calls go out from numbers bought on SignalWire, so this suits every country SignalWire sells in.
 */
class SignalWireVoiceAgentProvider implements VoiceAgentProvider
{
    use GuardsProviderCalls;

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

    public function key(): string
    {
        return 'signalwire';
    }

    public function label(): string
    {
        return 'SignalWire AI';
    }

    public function capabilities(): array
    {
        return [
            'languages' => ['en-US', 'en-GB', 'en-AU', 'en-IN', 'es-ES', 'es-419', 'fr-FR', 'fr-CA', 'de-DE', 'pt-BR', 'pt-PT', 'it-IT', 'nl-NL', 'hi-IN', 'ja-JP', 'multi'],
            // The words are kept; the audio is not.
            'recordings' => false,
            'transcripts' => true,
            'sip_import' => false,
        ];
    }

    public function configured(): bool
    {
        return filled($this->config->option('space')) && filled($this->config->credential('project_id')) && filled($this->config->credential('api_token'));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://'.$this->config->option('space').'/api')
            ->withBasicAuth((string) $this->config->credential('project_id'), (string) $this->config->credential('api_token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    /** Nothing is created at SignalWire: the instructions are returned for us to keep and send with each call. */
    public function upsertAgent(AgentSpec $spec, ?AgentRef $existing = null): AgentRef
    {
        $voice = $spec->voice->voiceId ?: (string) $this->config->option('default_voice', 'elevenlabs.rachel');

        return new AgentRef($existing?->agentId ?? 'sw_'.Str::lower(Str::random(20)), ['ai' => [
            'name' => $spec->name,
            'prompt' => $spec->prompt,
            'opening_line' => $spec->openingLine,
            'language' => $spec->voice->language,
            'voice' => $voice,
            'speed' => $spec->speakingSpeed,
        ]]);
    }

    public function deleteAgent(AgentRef $ref): void {}

    public function listVoices(?string $language = null): array
    {
        return [];
    }

    public function importNumber(string $e164, SipTrunk $trunk, ?AgentRef $outboundAgent = null): void
    {
        throw new UnsupportedOperation('SignalWire AI calls from numbers bought on SignalWire, so nothing is imported.');
    }

    public function setInboundAgent(string $e164, ?AgentRef $agent): void
    {
        throw new UnsupportedOperation('Answering incoming calls with SignalWire AI is not set up yet.');
    }

    public function deleteNumber(string $e164): void {}

    public function startCall(CallRequest $request): CallHandle
    {
        $ai = $this->instructions($request->agentId);
        $swml = $this->swml($ai, $request);

        $params = ['from' => $request->from, 'to' => $request->to, 'swml' => $swml];
        $hook = $this->hookUrl();
        if ($hook) {
            $params['status_url'] = $hook;
            $params['status_events'] = ['answered', 'ended'];
        }

        $res = $this->guard(fn () => $this->check($this->http()->post('/calling/calls', ['command' => 'dial', 'params' => $params]), 'place call'));
        $id = (string) ($res['id'] ?? $res['call_id'] ?? '');
        if ($id === '') {
            throw new ProviderException('SignalWire did not return a call id.');
        }

        return new CallHandle($id);
    }

    /**
     * What the call looks like from what SignalWire has told us. SignalWire reports back to us when
     * the call is answered and again when it ends, so there is nothing to ask it here.
     */
    public function getCall(string $callId): CallState
    {
        return new CallState($callId, CallStatus::Dialing);
    }

    public function getTranscript(string $callId): array
    {
        return [];
    }

    public function getRecordingUrl(string $callId): ?string
    {
        return null;
    }

    public function endCall(string $callId): void
    {
        $this->guard(fn () => $this->check($this->http()->timeout(15)->post('/calling/calls', [
            'command' => 'calling.end', 'id' => $callId, 'params' => ['reason' => 'hangup'],
        ]), 'end call'));
    }

    /**
     * A report is accepted when it carries SignalWire's signature or the password we put in the
     * address we gave it. The signature is checked only if the signing key was added.
     */
    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $first = fn (string $name) => is_array($headers[$name] ?? null) ? ($headers[$name][0] ?? null) : ($headers[$name] ?? null);

        $key = (string) $this->config->credential('signing_key', '');
        $signature = $first('x-signalwire-signature');
        $base = $this->hookUrl(withPassword: false);
        if ($key !== '' && is_string($signature) && $base) {
            // The address is hashed as we gave it, without the password we put in it.
            if (hash_equals(hash_hmac('sha1', $base.$rawBody, $key), strtolower($signature))) {
                return true;
            }
        }

        $auth = $first('authorization');
        $expected = 'Basic '.base64_encode(self::HOOK_USER.':'.$this->hookPassword());

        return is_string($auth) && $this->hookPassword() !== '' && hash_equals($expected, $auth);
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        if (($payload['action'] ?? null) === 'post_conversation') {
            return $this->parseReport($payload);
        }

        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        $callId = (string) ($params['call_id'] ?? '');
        $state = (string) ($params['call_state'] ?? '');

        if ($state === 'answered') {
            return new ParsedEvent("signalwire:answered:{$callId}", CallEventType::Started, $callId, $payload);
        }
        if ($state !== 'ended') {
            return new ParsedEvent("signalwire:{$state}:{$callId}", CallEventType::Unknown, $callId, $payload);
        }

        $answered = (int) ($params['answer_time'] ?? 0);
        $ended = (int) ($params['end_time'] ?? 0);
        $reason = match ($params['end_reason'] ?? null) {
            'noAnswer', 'abandoned' => 'dial_no_answer',
            'busy' => 'dial_busy',
            'decline' => 'dial_declined',
            'error', 'notFound' => 'dial_failed',
            default => $answered > 0 ? 'hangup' : 'dial_no_answer',
        };

        // A call that was never answered has no conversation to wait for.
        return new ParsedEvent("signalwire:ended:{$callId}", CallEventType::Ended, $callId, $payload, new CallState(
            callId: $callId,
            status: CallStatus::Completed,
            disconnectionReason: $reason,
            durationSeconds: $answered > 0 && $ended >= $answered ? (int) round(($ended - $answered) / 1000) : 0,
        ));
    }

    /** The end-of-call report: what was said, a summary, and the answers we asked the agent to give. */
    private function parseReport(array $payload): ParsedEvent
    {
        $callId = (string) ($payload['call_id'] ?? '');
        $log = is_array($payload['call_log'] ?? null) ? $payload['call_log'] : [];
        $transcript = collect($log)
            ->filter(fn ($e) => is_array($e) && in_array($e['role'] ?? null, ['user', 'assistant'], true) && filled($e['content'] ?? null))
            ->map(fn ($e) => ['role' => $e['role'] === 'user' ? 'user' : 'agent', 'content' => (string) $e['content']])
            ->values()->all();

        $answer = is_array($payload['post_prompt_data'] ?? null) ? $payload['post_prompt_data'] : [];
        $parsed = is_array($answer['parsed'][0] ?? null) ? $answer['parsed'][0] : [];
        $summary = (string) ($parsed['summary'] ?? $answer['substituted'] ?? '');

        $answeredAt = (int) ($payload['call_answer_date'] ?? 0);
        $endedAt = (int) ($payload['call_end_date'] ?? 0);
        $seconds = $answeredAt > 0 && $endedAt >= $answeredAt ? (int) round(($endedAt - $answeredAt) / 1_000_000) : 0;

        $reason = match (true) {
            $answeredAt === 0 => 'dial_no_answer',
            ($payload['call_ended_by'] ?? null) === 'caller' => 'user_hangup',
            default => 'agent_hangup',
        };

        $analysis = array_intersect_key($parsed, array_flip(array_column(RetellVoiceAgentProvider::analysisFields(), 'name')));

        return new ParsedEvent("signalwire:report:{$callId}", CallEventType::Analyzed, $callId, $payload, new CallState(
            callId: $callId,
            status: CallStatus::Completed,
            disconnectionReason: $reason,
            durationSeconds: $seconds,
            summary: $summary !== '' ? $summary : null,
            transcript: $transcript,
            analysis: $analysis,
        ));
    }

    private const HOOK_USER = 'signalwire';

    /** Both reports come back to us here. Null while the server has no public address. */
    private function hookUrl(bool $withPassword = true): ?string
    {
        $base = rtrim((string) config('calling.webhook_base_url'), '/');
        if ($base === '' || $this->hookPassword() === '') {
            return null;
        }
        $url = $base.'/webhooks/voice/signalwire';

        return $withPassword ? preg_replace('#^(https?://)#', '$1'.self::HOOK_USER.':'.$this->hookPassword().'@', $url) : $url;
    }

    /** Made from the account's own token, so nothing new has to be set up and nobody else can know it. */
    private function hookPassword(): string
    {
        $token = (string) $this->config->credential('api_token', '');

        return $token === '' ? '' : substr(hash_hmac('sha256', 'signalwire-report', $token), 0, 32);
    }

    /** @return array<string, mixed> */
    private function instructions(?string $agentId): array
    {
        $agent = $agentId ? Agent::withoutGlobalScopes()->where('provider_agent_id', $agentId)->first() : null;
        $ai = $agent?->provider_refs['ai'] ?? null;

        return is_array($ai) ? $ai : throw new ProviderException('This agent has not been published for SignalWire AI yet.');
    }

    /**
     * @param  array<string, mixed>  $ai
     * @return array<string, mixed>
     */
    private function swml(array $ai, CallRequest $request): array
    {
        $fill = [];
        foreach ($request->variables as $name => $value) {
            $fill['{{'.$name.'}}'] = (string) $value;
        }
        $say = fn (?string $text) => strtr((string) $text, $fill);

        $greeting = $say($request->variables['greeting'] ?? $ai['opening_line'] ?? '');
        $hook = $this->hookUrl();
        $limit = max(60, (int) ($request->maxCallSeconds ?? 180));

        $block = [
            'prompt' => ['text' => $say($ai['prompt'] ?? '')],
            'languages' => [[
                'name' => (string) ($ai['language'] ?? 'en-US'),
                'code' => (string) ($ai['language'] ?? 'en-US'),
                'voice' => (string) ($ai['voice'] ?? 'elevenlabs.rachel'),
            ]],
            'params' => array_filter([
                'static_greeting' => $greeting !== '' ? $greeting : null,
                // A caller who talks over the greeting is still heard; they are answered right after it.
                'static_greeting_no_barge' => false,
                'hard_stop_time' => $limit.'s',
                'hard_stop_prompt' => 'Time is nearly up. Wrap up politely and say goodbye.',
                'inactivity_timeout' => 45000,
            ], fn ($v) => $v !== null),
            'post_prompt' => ['text' => self::reportInstructions()],
        ];
        if ($hook) {
            $block['post_prompt_url'] = $hook;
        }

        return ['version' => '1.0.0', 'sections' => ['main' => [['ai' => $block], ['hangup' => (object) []]]]];
    }

    /** Asks the agent for the same answers the other voice service gives, so results look alike. */
    public static function reportInstructions(): string
    {
        $fields = collect(RetellVoiceAgentProvider::analysisFields())
            ->map(fn (array $f) => "- {$f['name']} ({$f['type']}): {$f['description']}")->implode("\n");

        return "Summarise the call in two or three sentences. Then answer with one JSON object that has the key \"summary\" (that summary) and these keys:\n{$fields}\nUse false, 0 or an empty string when something did not come up.";
    }
}
