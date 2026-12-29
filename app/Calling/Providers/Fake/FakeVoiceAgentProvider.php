<?php

namespace App\Calling\Providers\Fake;

use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\SipTrunk;
use App\Calling\Data\VoiceOption;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;

/** Sandbox voice agent: records what it was asked, places no real call. */
class FakeVoiceAgentProvider implements VoiceAgentProvider
{
    /** @var list<CallRequest> */
    public static array $calls = [];

    /** @var list<AgentSpec> */
    public static array $agents = [];

    /** @var array<string, ?string> number => answering agent id */
    public static array $inbound = [];

    /** When set, startCall throws this (to test retries and the circuit breaker). */
    public static ?ProviderException $failWith = null;

    public static function reset(): void
    {
        self::$calls = [];
        self::$agents = [];
        self::$inbound = [];
        self::$failWith = null;
    }

    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Sandbox voice agent (no real calls)';
    }

    public function capabilities(): array
    {
        return ['languages' => ['en-US', 'en-NG', 'yo', 'ig', 'ha', 'pcm'], 'recordings' => true, 'transcripts' => true, 'sip_import' => true];
    }

    public function configured(): bool
    {
        return true;
    }

    public function upsertAgent(AgentSpec $spec, ?AgentRef $existing = null): AgentRef
    {
        self::$agents[] = $spec;

        return new AgentRef($existing?->agentId ?? 'fake-agent-'.count(self::$agents), ['llm_id' => 'fake-llm']);
    }

    public function deleteAgent(AgentRef $ref): void {}

    public function listVoices(?string $language = null): array
    {
        return [new VoiceOption('fake-voice-1', 'Sandbox voice', 'fake', 'female', 'nigerian', 'en-NG', 'https://samples.example.test/fake-voice-1.mp3')];
    }

    public function importNumber(string $e164, SipTrunk $trunk, ?AgentRef $outboundAgent = null): void {}

    public function setInboundAgent(string $e164, ?AgentRef $agent): void
    {
        self::$inbound[$e164] = $agent?->agentId;
    }

    public function deleteNumber(string $e164): void {}

    public function startCall(CallRequest $request): CallHandle
    {
        if (self::$failWith) {
            throw self::$failWith;
        }
        self::$calls[] = $request;

        return new CallHandle('fake-call-'.substr(md5($request->idempotencyKey), 0, 12));
    }

    public function getCall(string $callId): CallState
    {
        return new CallState($callId, CallStatus::Completed, 'agent_hangup', 42, 'Sandbox call summary.', [['role' => 'agent', 'content' => 'Hello!'], ['role' => 'user', 'content' => 'Hi.']]);
    }

    public function getTranscript(string $callId): array
    {
        return $this->getCall($callId)->transcript;
    }

    public function getRecordingUrl(string $callId): ?string
    {
        return null;
    }

    public function endCall(string $callId): void {}

    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $sig = $headers['x-fake-signature'] ?? 'valid';

        return (is_array($sig) ? $sig[0] : $sig) !== 'invalid';
    }

    /**
     * Fake payload shape: {event: started|ended|analyzed|failed, call_id, duration?, summary?, analysis?, transcript?, disconnection_reason?}
     */
    public function parseWebhook(array $payload): ParsedEvent
    {
        $callId = (string) ($payload['call_id'] ?? '');
        $type = CallEventType::tryFrom((string) ($payload['event'] ?? '')) ?? CallEventType::Unknown;
        $status = match ($type) {
            CallEventType::Started => CallStatus::InProgress,
            CallEventType::Failed => CallStatus::Failed,
            default => CallStatus::Completed,
        };

        return new ParsedEvent(
            "fake:{$type->value}:{$callId}",
            $type,
            $callId,
            $payload,
            new CallState($callId, $status, $payload['disconnection_reason'] ?? null, $payload['duration'] ?? null, $payload['summary'] ?? null, $payload['transcript'] ?? [], $payload['recording_url'] ?? null, $payload['analysis'] ?? []),
            ($payload['direction'] ?? null) === 'inbound' ? ['from' => (string) ($payload['from_number'] ?? ''), 'to' => (string) ($payload['to_number'] ?? '')] : null,
        );
    }
}
