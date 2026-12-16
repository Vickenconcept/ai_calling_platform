<?php

namespace App\Calling\Providers\Fake;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Data\AvailableNumber;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\PurchasedNumber;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;

/**
 * Sandbox carrier: in memory, never touches a network, never costs money.
 * It is the default provider locally, and what the tests plug in.
 */
class FakeTelephonyProvider implements TelephonyProvider
{
    /** @var list<string> */
    public static array $bought = [];

    /** @var list<string> */
    public static array $released = [];

    /** When set, buyNumber throws this (to test failure handling). */
    public static ?\Throwable $failWith = null;

    /** @var list<CallRequest> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$bought = [];
        self::$calls = [];
        self::$released = [];
        self::$failWith = null;
    }

    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Sandbox carrier (no real calls)';
    }

    public function capabilities(): array
    {
        return ['search' => true, 'purchase' => true, 'direct_calls' => true, 'sip' => true, 'countries' => ['NG', 'US', 'GB']];
    }

    public function configured(): bool
    {
        return true;
    }

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        $prefix = match ($criteria->country) {
            'NG' => '+23480',
            'GB' => '+44203',
            default => '+1415',
        };

        return array_map(
            fn (int $i) => new AvailableNumber($prefix.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT), $criteria->country, $criteria->type, 150, 0, ['voice'], 'fake-offer-'.$i),
            range(1, min(5, $criteria->limit)),
        );
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        if (self::$failWith) {
            throw self::$failWith;
        }
        self::$bought[] = $number->e164;

        return new PurchasedNumber('fake-num-'.substr(md5($number->e164), 0, 8), $number->e164, $number->country, $number->monthlyCostCents, $this->sipTrunk('x'));
    }

    public function releaseNumber(string $providerNumberId): void
    {
        self::$released[] = $providerNumberId;
    }

    public function removeSipTrunk(string $providerNumberId, ?string $reference): void {}

    public function findNumberId(string $e164): ?string
    {
        return in_array($e164, self::$bought, true) ? 'fake-num-'.substr(md5($e164), 0, 8) : null;
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        return new SipTrunk('sandbox.invalid', 'user', 'pass');
    }

    public function startCall(CallRequest $request): CallHandle
    {
        self::$calls[] = $request;

        return new CallHandle('fake-tel-'.substr(md5($request->idempotencyKey), 0, 10));
    }

    public function getCall(string $callId): CallState
    {
        return new CallState($callId, CallStatus::Completed, 'agent_hangup', 30);
    }

    public function endCall(string $callId): void {}

    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $sig = $headers['x-fake-signature'] ?? 'valid';

        return (is_array($sig) ? $sig[0] : $sig) !== 'invalid';
    }

    public function parseWebhook(array $payload): ParsedEvent
    {
        $callId = (string) ($payload['call_id'] ?? '');

        return new ParsedEvent('fake-tel:'.($payload['event'] ?? 'event').':'.$callId, CallEventType::tryFrom((string) ($payload['event'] ?? '')) ?? CallEventType::Unknown, $callId, $payload);
    }
}
