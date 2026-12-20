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
 * Africa's Talking numbers. There is no way to buy one by API: the admin asks for it in their dashboard,
 * then registers it here. Calls then go out and come in over a SIP trunk that Africa's Talking sets up for
 * the number (its host and login are kept in the server settings).
 */
class AfricasTalkingTelephonyProvider implements TelephonyProvider
{
    public function __construct(private readonly ProviderConfig $config) {}

    public function key(): string
    {
        return 'africastalking';
    }

    public function label(): string
    {
        return "Africa's Talking";
    }

    public function capabilities(): array
    {
        return ['search' => false, 'purchase' => false, 'direct_calls' => false, 'sip' => true, 'countries' => ['NG']];
    }

    /** Ready once Africa's Talking has given the SIP address for the trunk. */
    public function configured(): bool
    {
        return filled($this->config->option('sip_host'));
    }

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        throw UnsupportedOperation::for($this->label(), 'number search (numbers are requested in its dashboard)');
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        throw UnsupportedOperation::for($this->label(), 'buying numbers (they are requested in its dashboard)');
    }

    public function releaseNumber(string $providerNumberId): void
    {
        // The number belongs to the Africa's Talking account; removing it here only forgets it.
    }

    /** A registered number is its own id: there is nothing to look up. */
    public function findNumberId(string $e164): ?string
    {
        return $e164;
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        if (! $this->configured()) {
            return null;
        }

        return new SipTrunk(
            (string) $this->config->option('sip_host'),
            filled($this->config->credential('sip_username')) ? (string) $this->config->credential('sip_username') : null,
            filled($this->config->credential('sip_password')) ? (string) $this->config->credential('sip_password') : null,
            (string) $this->config->option('sip_transport', 'UDP'),
            reference: 'at-'.$providerNumberId,
        );
    }

    public function removeSipTrunk(string $providerNumberId, ?string $reference): void {}

    public function startCall(CallRequest $request): CallHandle
    {
        throw UnsupportedOperation::for($this->label(), 'carrier-originated calls (the voice agent dials over SIP)');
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
        // Calls are reported by the voice provider; nothing is accepted from the carrier.
        return false;
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        return new ParsedEvent('africastalking:unknown:'.md5((string) json_encode($payload)), CallEventType::Unknown, '', $payload);
    }
}
