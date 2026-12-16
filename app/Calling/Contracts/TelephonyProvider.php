<?php

namespace App\Calling\Contracts;

use App\Calling\Data\AvailableNumber;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\PurchasedNumber;
use App\Calling\Data\SipTrunk;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;

/**
 * Carrier side: numbers and the phone line. Nothing outside an adapter may
 * know which vendor is behind this. Adapters throw UnsupportedOperation for
 * what their vendor cannot do (see capabilities()) and ProviderException for
 * vendor failures.
 */
interface TelephonyProvider
{
    public function key(): string;

    public function label(): string;

    /**
     * What this provider can do.
     *
     * @return array{search: bool, purchase: bool, direct_calls: bool, sip: bool, countries: list<string>}
     */
    public function capabilities(): array;

    /** True when the credentials/config needed to use the provider are present. */
    public function configured(): bool;

    /**
     * @return list<AvailableNumber>
     *
     * @throws UnsupportedOperation|ProviderException
     */
    public function searchNumbers(NumberSearchCriteria $criteria): array;

    /**
     * Buys a number. Costs money: callers must have explicit approval first.
     *
     * @throws UnsupportedOperation|ProviderException
     */
    public function buyNumber(AvailableNumber $number): PurchasedNumber;

    /** @throws UnsupportedOperation|ProviderException */
    public function releaseNumber(string $providerNumberId): void;

    /**
     * SIP details a voice-agent provider needs to dial through this number, creating the route at the
     * carrier if it needs one. Null when the provider has no SIP route.
     *
     * @throws ProviderException
     */
    public function sipTrunk(string $providerNumberId): ?SipTrunk;

    /**
     * Undoes whatever sipTrunk() created. `reference` is the SipTrunk reference it returned.
     *
     * @throws ProviderException
     */
    public function removeSipTrunk(string $providerNumberId, ?string $reference): void;

    /**
     * The carrier's id for a number this account holds, or null. Used to recover a purchase whose reply was lost.
     *
     * @throws ProviderException
     */
    public function findNumberId(string $e164): ?string;

    /**
     * Carrier-originated call (for setups where the carrier dials and bridges to the agent).
     *
     * @throws UnsupportedOperation|ProviderException
     */
    public function startCall(CallRequest $request): CallHandle;

    /** @throws UnsupportedOperation|ProviderException */
    public function getCall(string $callId): CallState;

    /** @throws UnsupportedOperation|ProviderException */
    public function endCall(string $callId): void;

    /** @param  array<string, string|list<string>>  $headers */
    public function verifyWebhook(array $headers, string $rawBody): bool;

    /** @param  array<string, mixed>  $payload */
    public function parseWebhook(array $payload): ParsedEvent;
}
