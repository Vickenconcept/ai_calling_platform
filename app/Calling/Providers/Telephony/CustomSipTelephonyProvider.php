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
 * Bring-your-own-carrier: the tenant (or an operator) already owns numbers at any
 * SIP carrier and supplies the trunk. Functional, not a stub: numbers are added
 * by hand and calls are placed by the voice agent provider over this trunk.
 */
class CustomSipTelephonyProvider implements TelephonyProvider
{
    public function __construct(private readonly ProviderConfig $config) {}

    public function key(): string
    {
        return 'custom_sip';
    }

    public function label(): string
    {
        return 'Custom SIP / bring your own carrier';
    }

    public function capabilities(): array
    {
        return ['search' => false, 'purchase' => false, 'direct_calls' => false, 'sip' => true, 'countries' => []];
    }

    public function configured(): bool
    {
        return filled($this->config->option('sip_termination_uri'));
    }

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        throw UnsupportedOperation::for($this->label(), 'number search: add the numbers you already own');
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        throw UnsupportedOperation::for($this->label(), 'number purchase: buy from your carrier, then add the number here');
    }

    public function releaseNumber(string $providerNumberId): void
    {
        // Nothing to release at a carrier we do not manage; the record is removed locally.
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
        throw UnsupportedOperation::for($this->label(), 'carrier-originated calls');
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
        return false;
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        return new ParsedEvent('custom_sip:unknown:'.md5(json_encode($payload)), CallEventType::Unknown, '', $payload);
    }
}
