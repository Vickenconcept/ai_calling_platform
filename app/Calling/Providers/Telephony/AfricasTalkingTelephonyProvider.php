<?php

namespace App\Calling\Providers\Telephony;

use App\Calling\Contracts\DialsIntoVoiceAgent;
use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Data\AvailableNumber;
use App\Calling\Data\CallHandle;
use App\Calling\Data\CallRequest;
use App\Calling\Data\CallState;
use App\Calling\Data\DialIn;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\ParsedEvent;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\PurchasedNumber;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallEventType;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Resilience\CircuitBreaker;
use App\Calling\Resilience\GuardsProviderCalls;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Africa's Talking numbers. There is no way to buy one by API: the admin asks for it in their dashboard,
 * then registers it here. Calls connect one of two ways:
 *  - with the account's username and API key: we ask Africa's Talking to ring the person, and when they
 *    answer it calls us back (see AfricasTalkingCallbackController) and we tell it to dial the voice service;
 *  - over a SIP trunk Africa's Talking sets up for the number (host and login in the server settings).
 */
class AfricasTalkingTelephonyProvider implements DialsIntoVoiceAgent, TelephonyProvider
{
    use GuardsProviderCalls;

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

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
        return ['search' => false, 'purchase' => false, 'direct_calls' => $this->dialsIn(), 'sip' => filled($this->config->option('sip_host')), 'countries' => ['NG']];
    }

    /** Ready with the account's username and API key, or once Africa's Talking has given the SIP address. */
    public function configured(): bool
    {
        return $this->dialsIn() || filled($this->config->option('sip_host'));
    }

    public function dialsIn(): bool
    {
        return filled($this->config->option('username')) && filled($this->config->credential('api_key'));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config->option('base_url', 'https://voice.africastalking.com'), '/'))
            ->withHeaders(['apiKey' => (string) $this->config->credential('api_key', '')])
            ->acceptJson()
            ->asForm()
            ->connectTimeout(5)
            ->timeout(30);
    }

    public function dialInto(CallRequest $request, DialIn $target): string
    {
        $res = $this->guard(fn () => $this->check($this->http()->post('/call', [
            'username' => (string) $this->config->option('username'),
            'from' => $request->from,
            'to' => $request->to,
        ]), 'place call'));

        $entry = (array) ($res['entries'][0] ?? []);
        $session = (string) ($entry['sessionId'] ?? '');
        if ($session === '' || strtolower((string) ($entry['status'] ?? '')) !== 'queued') {
            throw new ProviderException($this->label().' could not place the call: '.((string) ($entry['errorMessage'] ?? $res['errorMessage'] ?? 'no reason given')));
        }

        // When the person answers, Africa's Talking asks us what to do with the call. This is the answer.
        Cache::put(self::bridgeKey($session), [
            'sip_uri' => $target->sipUri, 'call_id' => $target->callId, 'from' => $request->from,
            'seconds' => max(60, (int) ($request->maxCallSeconds ?? 180)), 'answered' => false,
        ], now()->addMinutes(10));

        return $session;
    }

    public static function bridgeKey(string $sessionId): string
    {
        return 'calling:africastalking:bridge:'.$sessionId;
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
