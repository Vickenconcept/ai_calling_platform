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
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Resilience\CircuitBreaker;
use App\Calling\Resilience\GuardsProviderCalls;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * SignalWire numbers. The voice agent calls out through a SIP address that the account owner
 * sets up once in SignalWire (see .env.example); incoming calls go to a script resource that
 * forwards them to the voice agent.
 */
class SignalWireTelephonyProvider implements TelephonyProvider
{
    use GuardsProviderCalls;

    /** Where SignalWire says it supplies numbers. Outside the US and Canada the account must be enabled for it. */
    private const COUNTRIES = ['US', 'CA', 'GB', 'AU', 'IE', 'NZ'];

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
        return 'SignalWire';
    }

    public function capabilities(): array
    {
        return ['search' => true, 'purchase' => true, 'direct_calls' => false, 'sip' => true, 'countries' => self::COUNTRIES];
    }

    /** Enough to find and buy numbers. Calling needs the SIP address too: until it is set, bought numbers wait. */
    public function configured(): bool
    {
        return filled($this->config->option('space')) && filled($this->config->credential('project_id'))
            && filled($this->config->credential('api_token'));
    }

    private function canCall(): bool
    {
        return filled($this->config->option('sip_domain')) && filled($this->config->credential('sip_password'));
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

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        $country = strtoupper($criteria->country);
        if (! in_array($country, self::COUNTRIES, true)) {
            return [];
        }
        // The account's other search takes no country, so the country-by-country one is used.
        $path = '/laml/2010-04-01/Accounts/'.$this->config->credential('project_id')."/AvailablePhoneNumbers/{$country}/Local";
        $res = $this->guard(fn () => $this->check($this->http()->get($path, array_filter(['AreaCode' => $criteria->areaCode])), 'number search'));
        // The search answers no price: this is the published US monthly rental.
        $cents = (int) $this->config->option('monthly_cents', 50);

        return array_values(collect((array) ($res['available_phone_numbers'] ?? []))
            ->filter(fn ($n) => filled($n['phone_number'] ?? null))
            ->take($criteria->limit)
            ->map(fn ($n) => new AvailableNumber((string) $n['phone_number'], $country, $criteria->type, $cents))
            ->all());
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        $res = $this->guard(fn () => $this->check($this->http()->post('/relay/rest/phone_numbers', ['number' => $number->e164]), 'number purchase'));

        $id = (string) ($res['id'] ?? '');
        if ($id === '') {
            // The order may have gone through: retryable, so it is looked up rather than forgotten.
            throw new ProviderException('SignalWire number purchase returned no id');
        }

        return new PurchasedNumber($id, (string) ($res['number'] ?? $number->e164), $number->country, $number->monthlyCostCents);
    }

    /** SignalWire holds a new number for some days; releasing it before then is refused and retried later. */
    public function releaseNumber(string $providerNumberId): void
    {
        $this->guard(function () use ($providerNumberId) {
            $response = $this->http()->delete("/relay/rest/phone_numbers/{$providerNumberId}");
            if ($response->status() !== 404) {
                $this->check($response, 'number release');
            }
        });
    }

    public function findNumberId(string $e164): ?string
    {
        $res = $this->guard(fn () => $this->check($this->http()->get('/relay/rest/phone_numbers', ['filter_number' => $e164]), 'number list'));
        // The filter matches part of a number, so the whole one is compared here.
        $match = collect((array) ($res['data'] ?? []))->first(fn ($n) => ($n['number'] ?? null) === $e164);

        return filled($match['id'] ?? null) ? (string) $match['id'] : null;
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        // The number is kept and marked as needing setup; connecting it again later finishes the job.
        if (! $this->canCall()) {
            return null;
        }

        if (filled($resource = $this->config->option('inbound_resource_id'))) {
            // Only incoming calls depend on this, so trouble here is recorded and outgoing calls still work.
            rescue(fn () => $this->guard(fn () => $this->check($this->http()->post("/fabric/resources/{$resource}/phone_routes", [
                'phone_route_id' => $providerNumberId, 'handler' => 'calling',
            ]), 'routing incoming calls')));
        }

        return new SipTrunk(
            (string) $this->config->option('sip_domain'),
            (string) $this->config->credential('sip_username', 'retell'),
            (string) $this->config->credential('sip_password'),
            'TLS',
        );
    }

    /** The SIP address is shared by every number, so there is nothing to undo for one. */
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
        return new ParsedEvent('signalwire:unknown:'.md5(json_encode($payload)), CallEventType::Unknown, '', $payload);
    }
}
