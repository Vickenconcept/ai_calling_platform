<?php

namespace App\Calling\Providers\Telephony;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VerifiesIdentity;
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
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Zernio numbers, ported from Socifusion's ZernioVoiceClient. Zernio supplies the number
 * and the line; the voice agent reaches it over a SIP trunk
 * (create trunk -> attach number -> import into the voice provider).
 */
class ZernioTelephonyProvider implements TelephonyProvider, VerifiesIdentity
{
    use GuardsProviderCalls;

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

    public function key(): string
    {
        return 'zernio';
    }

    public function label(): string
    {
        return 'Zernio';
    }

    public function capabilities(): array
    {
        return ['search' => true, 'purchase' => true, 'direct_calls' => false, 'sip' => true, 'countries' => []];
    }

    public function configured(): bool
    {
        return filled($this->config->credential('api_key'));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config->option('base_url', 'https://zernio.com/api'), '/'))
            ->withToken((string) $this->config->credential('api_key', ''))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    /**
     * Zernio answers a US search with nothing unless it names an area code, so busy ones are tried
     * for the customer rather than asking them for one.
     */
    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        $found = $this->available($criteria, $criteria->areaCode);

        if ($found === [] && $criteria->areaCode === null && strtoupper($criteria->country) === 'US') {
            foreach (['415', '212', '305', '312', '206', '512', '702', '404'] as $areaCode) {
                $found = [...$found, ...$this->available($criteria, $areaCode)];
                if (count($found) >= 10) {
                    break;
                }
            }
        }

        // Zernio lists its monthly price per country, not on each number.
        $cents = $found === [] ? 0 : (int) rescue(fn () => collect($this->countryTypes($criteria->country))->first()['cents'] ?? 0, 0);

        return array_map(
            fn (AvailableNumber $n) => new AvailableNumber($n->e164, $n->country, $n->type, $cents),
            array_slice($found, 0, $criteria->limit),
        );
    }

    /** @return list<AvailableNumber> */
    private function available(NumberSearchCriteria $criteria, ?string $areaCode): array
    {
        $res = $this->guard(fn () => $this->check($this->http()->get('/v1/phone-numbers/available', array_filter([
            'country' => $criteria->country, 'areaCode' => $areaCode, 'limit' => $criteria->limit,
        ])), 'number search'));

        return array_values(collect((array) ($res['numbers'] ?? []))
            ->filter(fn ($n) => filled($n['phoneNumber'] ?? null))
            ->map(fn ($n) => new AvailableNumber((string) $n['phoneNumber'], $criteria->country, $criteria->type))
            ->all());
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        $profileId = $this->ensureProfileId();
        $res = $this->guard(fn () => $this->check($this->http()->post('/v1/phone-numbers/purchase', [
            'profileId' => $profileId,
            'phoneNumber' => $number->e164,
            'country' => $number->country,
            'connectWhatsapp' => false,
            'purchaseIntentId' => $number->reference,
        ]), 'number purchase'));

        // In both cases nothing was bought.
        if (($res['status'] ?? '') === 'kyc_required') {
            throw new ProviderException('That number needs an identity check first.', false, 422);
        }
        if (filled($res['checkoutUrl'] ?? null)) {
            throw new ProviderException('Zernio needs payment setup before it will sell a number.', false, 402);
        }

        $id = (string) (data_get($res, 'phoneNumber.id') ?? $res['numberId'] ?? '');
        if ($id === '') {
            // The order may have gone through: retryable, so it is looked up rather than forgotten.
            throw new ProviderException('Zernio number purchase returned no id');
        }

        return new PurchasedNumber($id, (string) (data_get($res, 'phoneNumber.phoneNumber') ?? $number->e164), $number->country, $number->monthlyCostCents);
    }

    public function releaseNumber(string $providerNumberId): void
    {
        $this->guard(function () use ($providerNumberId) {
            $response = $this->http()->delete("/v1/phone-numbers/{$providerNumberId}");

            // Already released, or being released.
            if ($response->status() === 400 && str_contains(strtolower($response->body()), 'releas')) {
                return;
            }
            $this->checkGone($response, 'number release');
        });
    }

    public function findNumberId(string $e164): ?string
    {
        $profileId = $this->findProfileId();
        if ($profileId === null) {
            return null;
        }

        $match = collect($this->allNumbers())->first(fn ($n) => ($n['phoneNumber'] ?? null) === $e164
            && (data_get($n, 'profileId._id') ?? data_get($n, 'profileId')) === $profileId
            && ($n['status'] ?? '') === 'active');

        return filled($match['_id'] ?? null) ? (string) $match['_id'] : null;
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        // The carrier refuses to attach a number that still has its own calling switched on.
        $this->guard(function () use ($providerNumberId) {
            $response = $this->http()->delete("/v1/phone-numbers/{$providerNumberId}/voice");
            if ($response->status() !== 409) {
                $this->check($response, 'turning off number calling');
            }
        });

        $res = $this->guard(fn () => $this->check($this->http()->post('/v1/phone-numbers/sip-trunks', [
            'label' => 'AI Calling '.$providerNumberId,
            'sipHost' => (string) $this->config->option('retell_sip_host', 'sip.retellai.com'),
            'sipPort' => (int) $this->config->option('retell_sip_port', 5060),
            'transport' => (string) $this->config->option('retell_sip_transport', 'tcp'),
        ]), 'trunk creation'));
        $trunkId = (string) ($res['id'] ?? '');

        try {
            $this->guard(fn () => $this->check($this->http()->post("/v1/phone-numbers/{$providerNumberId}/sip-trunk", ['trunkId' => $trunkId]), 'attaching the number'));
        } catch (ProviderException $e) {
            rescue(fn () => $this->removeSipTrunk($providerNumberId, $trunkId));

            throw $e;
        }

        // The password is shown only once, here.
        return new SipTrunk(
            (string) data_get($res, 'termination.uri', 'sip.telnyx.com'),
            (string) data_get($res, 'termination.username', ''),
            (string) ($res['digestPassword'] ?? ''),
            reference: $trunkId,
        );
    }

    public function removeSipTrunk(string $providerNumberId, ?string $reference): void
    {
        $this->guard(fn () => $this->checkGone($this->http()->delete("/v1/phone-numbers/{$providerNumberId}/sip-trunk"), 'detaching the number'));

        if (filled($reference)) {
            $this->guard(fn () => $this->checkGone($this->http()->delete("/v1/phone-numbers/sip-trunks/{$reference}"), 'trunk removal'));
        }
    }

    public function typesNeedingDocuments(string $country): array
    {
        $types = array_map(fn (array $t) => $t['kyc'], $this->countryTypes($country));

        // Only when every type needs documents; otherwise one can be bought straight away.
        return $types !== [] && ! in_array(false, $types, true) ? array_keys($types) : [];
    }

    /** @return array<string, array{kyc: bool, cents: int}> number types that can be bought and called */
    private function countryTypes(string $country): array
    {
        $rules = Cache::remember('calling:zernio:country-types', now()->addHours(6), function () {
            $res = $this->guard(fn () => $this->check($this->http()->timeout(15)->get('/v1/phone-numbers/countries'), 'country list'));

            return collect((array) ($res['countries'] ?? []))->mapWithKeys(function ($country) {
                $types = collect((array) ($country['types'] ?? []))
                    ->filter(fn ($t) => ($t['fulfilment'] ?? 'instant') === 'instant' && ($t['callsAvailable'] ?? true)
                        && in_array($t['numberType'] ?? '', ['local', 'national', 'mobile'], true));

                return [(string) $country['code'] => $types->mapWithKeys(fn ($t) => [$t['numberType'] => [
                    'kyc' => (bool) ($t['needsKyc'] ?? false),
                    'cents' => (int) ($t['monthlyCents'] ?? $country['monthlyCents'] ?? 0),
                ]])->all()];
            })->all();
        });

        return $rules[strtoupper($country)] ?? [];
    }

    public function createVerificationLink(string $country, string $type, string $reference, string $returnUrl): array
    {
        $profileId = $this->ensureProfileId();
        $res = $this->guard(fn () => $this->check($this->http()->post('/v1/phone-numbers/kyc/share', [
            'profileId' => $profileId,
            'country' => strtoupper($country),
            'numberType' => $type,
            'purchaseIntentId' => $reference,
            'redirect_url' => $returnUrl,
            'branding' => ['companyName' => mb_substr((string) config('app.name'), 0, 60)],
        ]), 'verification page'));

        $url = (string) ($res['url'] ?? '');
        if (! str_starts_with($url, 'https://')) {
            throw new ProviderException('Zernio returned no verification page', false);
        }

        return ['url' => $url, 'expires_at' => filled($res['expiresAt'] ?? null) ? Carbon::parse((string) $res['expiresAt']) : null];
    }

    public function ordersByReference(): array
    {
        $out = [];
        foreach ($this->allNumbers() as $n) {
            $reference = (string) ($n['purchaseIntentId'] ?? '');
            // An order can show up twice (a refused try and its replacement): the live one counts.
            if ($reference === '' || blank($n['_id'] ?? null) || (isset($out[$reference]) && ($n['status'] ?? '') !== 'active')) {
                continue;
            }
            $number = (string) ($n['phoneNumber'] ?? '');
            $out[$reference] = [
                'id' => (string) $n['_id'],
                'e164' => str_starts_with($number, '+') ? $number : null,
                'status' => (string) ($n['status'] ?? ''),
                'action_needed' => ($n['regulatoryInfoStatus'] ?? null) === 'action_required',
                'note' => filled($n['regulatoryReviewComment'] ?? null) ? mb_substr((string) $n['regulatoryReviewComment'], 0, 300) : null,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allNumbers(): array
    {
        $res = $this->guard(fn () => $this->check($this->http()->get('/v1/phone-numbers'), 'number list'));

        return array_values((array) ($res['numbers'] ?? []));
    }

    private function findProfileId(): ?string
    {
        if (filled($configured = $this->config->option('profile_id'))) {
            return (string) $configured;
        }

        $name = (string) $this->config->option('profile_name', 'AI Calling');
        $res = $this->guard(fn () => $this->check($this->http()->get('/v1/profiles', ['name' => $name, 'includeOverLimit' => 'true']), 'profile list'));
        // Match the name here too, so another product's profile can never be picked.
        $match = collect((array) ($res['profiles'] ?? []))->first(fn ($p) => ($p['name'] ?? null) === $name);

        return filled($match['_id'] ?? null) ? (string) $match['_id'] : null;
    }

    private function ensureProfileId(): string
    {
        if ($found = $this->findProfileId()) {
            return $found;
        }

        return $this->guard(function () {
            $response = $this->http()->post('/v1/profiles', [
                'name' => (string) $this->config->option('profile_name', 'AI Calling'),
                'description' => 'Phone numbers for this app only.',
            ]);

            // Created by another request in the meantime.
            if ($response->status() === 409 && filled($existing = $response->json('details.existingProfileId'))) {
                return (string) $existing;
            }

            $id = (string) data_get($this->check($response, 'profile creation'), 'profile._id', '');

            return $id !== '' ? $id : throw new ProviderException('Zernio profile creation returned no id', false);
        });
    }

    /** For removing something: finding it gone already is as good. */
    private function checkGone(Response $response, string $what): void
    {
        if ($response->status() !== 404) {
            $this->check($response, $what);
        }
    }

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
        return new ParsedEvent('zernio:unknown:'.md5(json_encode($payload)), CallEventType::Unknown, '', $payload);
    }
}
