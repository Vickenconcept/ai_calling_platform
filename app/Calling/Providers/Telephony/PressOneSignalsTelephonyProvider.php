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
use App\Calling\Support\PhoneRegions;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Signals by PressOne: Nigerian numbers and the line to Nigerian networks. Built from the schema the
 * live API publishes (https://api.signals.pressone.africa/openapi.json). A number is a "block" of one.
 * The voice agent dials out through a SIP trunk with a username and password:
 * hold -> quote -> assign, then trunk -> credential -> route the number to it.
 */
class PressOneSignalsTelephonyProvider implements TelephonyProvider
{
    use GuardsProviderCalls;

    private const API_VERSION = '2026-10-27';

    private const SIP_HOST = 'sip.trunk.pressone.co';

    public function __construct(private readonly ProviderConfig $config, ?CircuitBreaker $breaker = null)
    {
        $this->breaker = $breaker;
    }

    public function key(): string
    {
        return 'pressone';
    }

    public function label(): string
    {
        return 'PressOne Signals';
    }

    public function capabilities(): array
    {
        return ['search' => true, 'purchase' => true, 'direct_calls' => false, 'sip' => true, 'countries' => ['NG']];
    }

    public function configured(): bool
    {
        return filled($this->config->credential('api_key'));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config->option('base_url', 'https://api.signals.pressone.africa'), '/'))
            ->withToken((string) $this->config->credential('api_key', ''))
            ->withHeaders(['Signals-Version' => self::API_VERSION])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<mixed>
     */
    private function send(string $method, string $path, string $what, array $data = [], array $headers = []): array
    {
        return $this->guard(fn () => $this->check(
            $this->http()->withHeaders($headers)->send($method, $path, $data === [] ? [] : [$method === 'GET' ? 'query' : 'json' => $data]),
            $what,
        ));
    }

    /** @return array{Idempotency-Key: string} */
    private function once(?string $key = null): array
    {
        return ['Idempotency-Key' => $key ?? (string) Str::uuid()];
    }

    public function searchNumbers(NumberSearchCriteria $criteria): array
    {
        $res = $this->send('GET', '/numbers/blocks/search', 'number search', ['size' => 1]);

        return array_values(collect((array) ($res['data'] ?? []))
            ->take($criteria->limit)
            ->map(function (array $n) {
                $e164 = PhoneRegions::normalize((string) ($n['start'] ?? ''), 'NG');

                return $e164 === null ? null : new AvailableNumber(
                    $e164,
                    'NG',
                    'local',
                    $this->cents((int) ($n['monthly_minor'] ?? 0)),
                    $this->cents((int) ($n['setup_minor'] ?? 0)),
                    providerOfferId: $n['start'].':'.$n['end'],
                );
            })
            ->filter()
            ->all());
    }

    /** Signals charges in kobo; the platform's credit is in US cents. */
    private function cents(int $kobo): int
    {
        return (int) ceil($kobo / max(1, (int) $this->config->option('ngn_per_usd', 1400)));
    }

    public function buyNumber(AvailableNumber $number): PurchasedNumber
    {
        [$start, $end] = explode(':', (string) $number->providerOfferId) + [1 => ''];
        $blockId = null;

        try {
            $hold = $this->send('POST', '/numbers/blocks/holds', 'reserving the number', ['start' => $start, 'end' => $end ?: $start, 'size' => 1], $this->once());
            $blockId = (string) ($hold['block_id'] ?? '');
            $quoteId = (string) data_get($hold, 'quote.id');
            $quote = $this->send('GET', "/numbers/quotes/{$quoteId}", 'price quote');
        } catch (ProviderException $e) {
            // Nothing has been charged yet, so this is a plain refusal.
            if ($blockId) {
                rescue(fn () => $this->send('DELETE', "/numbers/blocks/{$blockId}/hold", 'dropping the reservation', [], $this->once()));
            }

            throw new ProviderException($e->getMessage(), false, $e->status);
        }

        $order = $this->send('POST', "/numbers/blocks/{$blockId}/assign", 'number purchase', [
            'quote_id' => $quoteId, 'quote_hash' => (string) ($quote['quote_hash'] ?? ''),
        ], $this->once($number->reference));

        if (($order['state'] ?? '') === 'failed') {
            throw new ProviderException('PressOne could not charge the order. Check the account balance.', false, 402);
        }

        return new PurchasedNumber($blockId, $number->e164, 'NG', $number->monthlyCostCents);
    }

    public function releaseNumber(string $providerNumberId): void
    {
        $block = $this->find("/numbers/blocks/{$providerNumberId}", 'number lookup');
        if (! $block || in_array($block['status'] ?? '', ['pending_release', 'quarantined'], true)) {
            return;
        }

        $this->send('POST', "/numbers/blocks/{$providerNumberId}/release", 'number release', ['start' => $block['start'], 'end' => $block['end']], $this->once());
    }

    public function findNumberId(string $e164): ?string
    {
        $res = $this->send('GET', '/numbers/blocks', 'number list');
        $match = collect((array) ($res['data'] ?? []))->first(
            fn (array $b) => ($b['status'] ?? '') === 'active' && PhoneRegions::normalize((string) $b['start'], 'NG') === $e164,
        );

        return filled($match['id'] ?? null) ? (string) $match['id'] : null;
    }

    public function sipTrunk(string $providerNumberId): ?SipTrunk
    {
        $block = $this->send('GET', "/numbers/blocks/{$providerNumberId}", 'number lookup');
        if (($block['status'] ?? '') !== 'active') {
            // The charge is still going through; the caller retries.
            throw new ProviderException('PressOne has not activated this number yet.');
        }

        // Inbound calls on the number go to the voice agent. A trunk must accept inbound to hold a number at all.
        $created = $this->send('POST', '/trunks', 'trunk creation', [
            'name' => 'aicp-'.Str::lower(Str::random(12)),
            'direction' => 'both',
            'auth_mode' => 'digest',
            'sources' => [],
            'targets' => [['sip_uri' => (string) $this->config->option('inbound_sip_uri', 'sip:sip.retellai.com'), 'transport' => 'tcp', 'priority' => 1, 'weight' => 1]],
            'codecs' => ['PCMA', 'PCMU'],
            'media_security' => 'rtp',
            'require_tls' => false,
            'source_validation' => 'relaxed',
            'outbound_policy_id' => $this->outboundPolicyId(),
        ], $this->once());
        $trunkId = (string) data_get($created, 'trunk.id');

        try {
            $trunk = $this->send('GET', "/trunks/{$trunkId}", 'trunk lookup');
            $credential = $this->send('POST', "/trunks/{$trunkId}/digest-credentials", 'trunk password', ['realm' => self::SIP_HOST], $this->once() + ['If-Match' => '"'.$trunk['revision'].'"']);

            $this->route($providerNumberId, ['type' => 'trunk', 'id' => $trunkId]);
        } catch (ProviderException $e) {
            rescue(fn () => $this->removeSipTrunk($providerNumberId, $trunkId));

            throw $e;
        }

        return new SipTrunk(
            (string) $this->config->option('sip_termination_uri', self::SIP_HOST),
            (string) ($credential['username'] ?? ''),
            (string) ($credential['password'] ?? ''),
            reference: $trunkId,
        );
    }

    public function removeSipTrunk(string $providerNumberId, ?string $reference): void
    {
        $this->route($providerNumberId, null);

        $trunk = filled($reference) ? $this->find("/trunks/{$reference}", 'trunk lookup') : null;
        if (! $trunk || in_array($trunk['status'] ?? '', ['releasing', 'released'], true)) {
            return;
        }

        // A trunk with a calling policy still attached cannot be removed.
        $trunk = $this->send('PUT', "/trunks/{$reference}/outbound-policy", 'detaching the calling policy', ['policy_id' => null], ['If-Match' => '"'.$trunk['revision'].'"']);
        $this->send('DELETE', "/trunks/{$reference}", 'trunk removal', ['confirm_name' => $trunk['name']], $this->once() + ['If-Match' => '"'.$trunk['revision'].'"']);
    }

    /** @param  array{type: string, id: string}|null  $target */
    private function route(string $blockId, ?array $target): void
    {
        $block = $this->find("/numbers/blocks/{$blockId}", 'number lookup');
        if (! $block || ($target === null && ($block['routes'] ?? []) === [])) {
            return;
        }

        $this->send('PUT', "/numbers/blocks/{$blockId}/routes", 'routing the number', [
            'slices' => [['start' => $block['start'], 'end' => $block['end'], 'target' => $target]],
        ], $this->once() + ['If-Match' => '"'.$block['revision'].'"']);
    }

    /** Signals refuses outbound calls on a trunk without a calling policy. New policies allow Nigeria. */
    private function outboundPolicyId(): string
    {
        $name = (string) $this->config->option('outbound_policy_name', 'ai-calling');
        $existing = collect((array) ($this->send('GET', '/outbound-policies', 'calling policy list')['data'] ?? []))
            ->first(fn (array $p) => ($p['name'] ?? null) === $name && ($p['status'] ?? 'active') === 'active');

        return (string) ($existing['id'] ?? $this->send('POST', '/outbound-policies', 'calling policy creation', [
            'name' => $name, 'recording_mode' => 'off', 'recording_channels' => 2, 'recording_retention_days' => 30,
        ], $this->once())['id'] ?? '');
    }

    /** @return array<mixed>|null null when it no longer exists */
    private function find(string $path, string $what): ?array
    {
        try {
            return $this->send('GET', $path, $what);
        } catch (ProviderException $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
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
        return new ParsedEvent('pressone:unknown:'.md5(json_encode($payload)), CallEventType::Unknown, '', $payload);
    }
}
