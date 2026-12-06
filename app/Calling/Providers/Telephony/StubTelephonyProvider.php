<?php

namespace App\Calling\Providers\Telephony;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Data\AvailableNumber;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\PurchasedNumber;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallEventType;
use App\Calling\Exceptions\UnsupportedOperation;

/**
 * Base for carriers whose API is not wired yet. They register, show up in the
 * registry with real capabilities, expose the SIP trunk from tenant config (so
 * a hand-provisioned number already works with Retell), and refuse everything
 * else with a clear UnsupportedOperation instead of pretending.
 */
abstract class StubTelephonyProvider implements TelephonyProvider
{
    public function __construct(protected readonly ProviderConfig $config) {}

    /** Marker for the UI and docs: the adapter is a stub. */
    public function isStub(): bool
    {
        return true;
    }

    public function configured(): bool
    {
        return filled($this->config->option('sip_termination_uri')) || filled($this->config->credential('api_key'));
    }

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        throw UnsupportedOperation::for($this->label(), 'number search (API adapter not implemented yet)');
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        throw UnsupportedOperation::for($this->label(), 'number purchase (API adapter not implemented yet)');
    }

    public function releaseNumber(string $providerNumberId): void
    {
        throw UnsupportedOperation::for($this->label(), 'releasing numbers (API adapter not implemented yet)');
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        $uri = $this->config->option('sip_termination_uri');
        if (! is_string($uri) || $uri === '') {
            return null;
        }

        return new SipTrunk($uri, $this->config->credential('sip_username'), $this->config->credential('sip_password'), (string) $this->config->option('sip_transport', 'TCP'));
    }

    public function startCall(CallRequest $request): CallHandle
    {
        throw UnsupportedOperation::for($this->label(), 'carrier-originated calls (use the voice agent provider over SIP)');
    }

    public function getCall(string $callId): CallState
    {
        throw UnsupportedOperation::for($this->label(), 'call lookup');
    }

    public function endCall(string $callId): void
    {
        throw UnsupportedOperation::for($this->label(), 'ending calls');
    }

    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        // Fail closed until the vendor's signature scheme is implemented.
        return false;
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        return new ParsedEvent($this->key().':unknown:'.md5(json_encode($payload)), CallEventType::Unknown, (string) ($payload['call_id'] ?? ''), $payload);
    }
}
