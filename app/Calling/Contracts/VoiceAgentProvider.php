<?php

namespace App\Calling\Contracts;

use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\SipTrunk;
use App\Calling\Data\VoiceOption;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;

/**
 * The AI that talks on the call (Retell first). Owns agent definitions, the
 * live conversation, transcripts and recordings.
 */
interface VoiceAgentProvider
{
    public function key(): string;

    public function label(): string;

    /**
     * @return array{languages: list<string>, recordings: bool, transcripts: bool, sip_import: bool}
     */
    public function capabilities(): array;

    public function configured(): bool;

    /**
     * Create or update the vendor-side agent. Pass the previous ref to update in place.
     *
     * @throws ProviderException
     */
    public function upsertAgent(AgentSpec $spec, ?AgentRef $existing = null): AgentRef;

    /** @throws ProviderException */
    public function deleteAgent(AgentRef $ref): void;

    /**
     * @return list<VoiceOption>
     *
     * @throws ProviderException
     */
    public function listVoices(?string $language = null): array;

    /**
     * Register a carrier number (reached over SIP) so the agent can dial through it.
     *
     * @throws UnsupportedOperation|ProviderException
     */
    public function importNumber(string $e164, SipTrunk $trunk, ?AgentRef $outboundAgent = null): void;

    /**
     * Who picks up when someone calls an imported number; null means nobody.
     *
     * @throws ProviderException
     */
    public function setInboundAgent(string $e164, ?AgentRef $agent): void;

    /** @throws ProviderException */
    public function deleteNumber(string $e164): void;

    /**
     * Places an outbound call. The idempotency key makes retries safe.
     *
     * @throws ProviderException
     */
    public function startCall(CallRequest $request): CallHandle;

    /** @throws ProviderException */
    public function getCall(string $callId): CallState;

    /** @return list<array{role: string, content: string}> */
    public function getTranscript(string $callId): array;

    public function getRecordingUrl(string $callId): ?string;

    /** @throws ProviderException */
    public function endCall(string $callId): void;

    /** @param  array<string, string|list<string>>  $headers */
    public function verifyWebhook(array $headers, string $rawBody): bool;

    /** @param  array<string, mixed>  $payload */
    public function parseWebhook(array $payload): ParsedEvent;
}
