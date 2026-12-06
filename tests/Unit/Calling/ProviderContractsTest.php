<?php

namespace Tests\Unit\Calling;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\AvailableNumber;
use App\Calling\Data\CallRequest;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\ProviderConfig;
use App\Calling\Data\ResolvedVoice;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderUnavailable;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Providers\Telephony\CustomSipTelephonyProvider;
use App\Calling\Providers\Telephony\KrosAiTelephonyProvider;
use App\Calling\Providers\Telephony\PressOneSignalsTelephonyProvider;
use App\Calling\Providers\Telephony\VonageTelephonyProvider;
use App\Calling\Resilience\CircuitBreaker;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProviderContractsTest extends TestCase
{
    public static function telephonyProviders(): array
    {
        $sip = new ProviderConfig('byo', ['sip_username' => 'u', 'sip_password' => 'p'], ['sip_termination_uri' => 'sip.example.test']);

        return [
            'fake' => [fn () => new FakeTelephonyProvider],
            'krosai' => [fn () => new KrosAiTelephonyProvider($sip)],
            'pressone' => [fn () => new PressOneSignalsTelephonyProvider($sip)],
            'vonage' => [fn () => new VonageTelephonyProvider($sip)],
            'custom_sip' => [fn () => new CustomSipTelephonyProvider($sip)],
        ];
    }

    #[DataProvider('telephonyProviders')]
    public function test_every_telephony_adapter_honours_the_contract(\Closure $make): void
    {
        /** @var TelephonyProvider $p */
        $p = $make();

        $this->assertInstanceOf(TelephonyProvider::class, $p);
        $this->assertNotSame('', $p->key());
        $this->assertNotSame('', $p->label());
        $this->assertSame(['search', 'purchase', 'direct_calls', 'sip', 'countries'], array_keys($p->capabilities()));
        $this->assertFalse($p->verifyWebhook([], '{}') && $p->key() !== 'fake', 'real adapters must fail closed until signatures are implemented');
        $this->assertSame(CallEventType::Unknown, $p->parseWebhook(['x' => 1])->type);

        // What a provider says it cannot do must raise UnsupportedOperation, never silently succeed.
        if (! $p->capabilities()['search']) {
            $this->expectException(UnsupportedOperation::class);
            $p->searchNumbers(new NumberSearchCriteria('NG'));
        }
    }

    public function test_sip_capable_providers_expose_the_trunk_from_config(): void
    {
        $trunk = (new CustomSipTelephonyProvider(new ProviderConfig('byo', ['sip_username' => 'u', 'sip_password' => 'p'], ['sip_termination_uri' => 'sip.example.test'])))->sipTrunk('x');

        $this->assertSame('sip.example.test', $trunk->terminationUri);
        $this->assertSame('u', $trunk->username);
        $this->assertNull((new CustomSipTelephonyProvider(new ProviderConfig))->sipTrunk('x'));
    }

    public function test_stub_carriers_refuse_to_buy_numbers(): void
    {
        $this->expectException(UnsupportedOperation::class);
        (new KrosAiTelephonyProvider(new ProviderConfig))->buyNumber(new AvailableNumber('+2348000000000', 'NG'));
    }

    public function test_fake_telephony_searches_and_buys_without_network(): void
    {
        Http::fake();
        $fake = new FakeTelephonyProvider;
        $found = $fake->searchNumbers(new NumberSearchCriteria('NG', limit: 3));
        $bought = $fake->buyNumber($found[0]);

        $this->assertCount(3, $found);
        $this->assertStringStartsWith('+234', $found[0]->e164);
        $this->assertSame($found[0]->e164, $bought->e164);
        Http::assertNothingSent();
    }

    public function test_fake_voice_agent_implements_the_contract_and_records_calls(): void
    {
        FakeVoiceAgentProvider::reset();
        $p = new FakeVoiceAgentProvider;
        $this->assertInstanceOf(VoiceAgentProvider::class, $p);

        $ref = $p->upsertAgent(new AgentSpec('Ada', 'prompt', new ResolvedVoice('x', null, 'en-US', 'native')));
        $handle = $p->startCall(new CallRequest('+2348011112222', '+2348033334444', 'key-1', $ref->agentId));

        $this->assertCount(1, FakeVoiceAgentProvider::$calls);
        $this->assertStringStartsWith('fake-call-', $handle->callId);
        $this->assertSame(CallStatus::Completed, $p->getCall($handle->callId)->status);
        $this->assertNotEmpty($p->getTranscript($handle->callId));
    }

    private function retell(?CircuitBreaker $breaker = null): RetellVoiceAgentProvider
    {
        return new RetellVoiceAgentProvider(new ProviderConfig('managed', ['api_key' => 'test-key'], ['base_url' => 'https://retell.test']), $breaker ?? new CircuitBreaker(3, 60));
    }

    public function test_retell_adapter_creates_agent_and_places_call_through_the_contract(): void
    {
        Http::fake([
            'retell.test/create-retell-llm' => Http::response(['llm_id' => 'llm_1']),
            'retell.test/create-agent' => Http::response(['agent_id' => 'agent_1']),
            'retell.test/v2/create-phone-call' => Http::response(['call_id' => 'call_1']),
        ]);

        $retell = $this->retell();
        $ref = $retell->upsertAgent(new AgentSpec('Ada', 'be nice', new ResolvedVoice('ng', 'v1', 'en-GB', 'approximate'), 'Hello', transferNumber: '+2348000000001'));
        $handle = $retell->startCall(new CallRequest('+2348011112222', '+2348033334444', 'camp 1/cc 2', 'agent_1', ['contact_name' => 'Tunde'], ['call_id' => 7], 300));

        $this->assertSame('agent_1', $ref->agentId);
        $this->assertSame('llm_1', $ref->extra['llm_id']);
        $this->assertSame('call_1', $handle->callId);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create-agent') && $r['language'] === 'en-GB' && $r['voice_id'] === 'v1');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v2/create-phone-call') && $r['idempotency_key'] === 'camp-1-cc-2' && $r['agent_override']['agent']['max_call_duration_ms'] === 300000 && $r->hasHeader('Authorization'));
    }

    public function test_retell_webhooks_are_verified_and_normalised(): void
    {
        $retell = $this->retell();
        $body = json_encode(['event' => 'call_analyzed', 'call' => [
            'call_id' => 'c1', 'call_status' => 'ended', 'duration_ms' => 61000, 'disconnection_reason' => 'agent_hangup',
            'transcript_object' => [['role' => 'agent', 'content' => 'Hi'], ['role' => 'user', 'content' => 'Hello']],
            'call_analysis' => ['call_summary' => 'Nice call', 'custom_analysis_data' => ['interested' => true, 'interest_score' => 80]],
            'call_cost' => ['combined_cost' => 12.4],
        ]]);
        $ts = (string) (int) (microtime(true) * 1000);
        $sig = "v={$ts},d=".hash_hmac('sha256', $body.$ts, 'test-key');

        $this->assertTrue($retell->verifyWebhook(['X-Retell-Signature' => $sig], $body));
        $this->assertFalse($retell->verifyWebhook(['X-Retell-Signature' => "v={$ts},d=deadbeef"], $body));
        $this->assertFalse($retell->verifyWebhook([], $body));

        $event = $retell->parseWebhook(json_decode($body, true));
        $this->assertSame(CallEventType::Analyzed, $event->type);
        $this->assertSame('retell:call_analyzed:c1', $event->eventKey);
        $this->assertSame(CallStatus::Completed, $event->state->status);
        $this->assertSame(61, $event->state->durationSeconds);
        $this->assertSame('Nice call', $event->state->summary);
        $this->assertTrue($event->state->analysis['interested']);
        $this->assertSame(12, $event->state->costCents);
        $this->assertCount(2, $event->state->transcript);
    }

    public function test_circuit_breaker_opens_after_repeated_vendor_failures_and_fails_fast(): void
    {
        Cache::flush();
        Http::fake(['retell.test/*' => Http::response('boom', 503)]);
        $retell = $this->retell(new CircuitBreaker(3, 60));
        $req = new CallRequest('+1', '+2', 'k', 'a');

        for ($i = 0; $i < 3; $i++) {
            try {
                $retell->startCall($req);
                $this->fail('expected failure');
            } catch (ProviderException $e) {
                $this->assertTrue($e->retryable);
                $this->assertNotInstanceOf(ProviderUnavailable::class, $e);
            }
        }

        Http::assertSentCount(3);
        $this->expectException(ProviderUnavailable::class);
        try {
            $retell->startCall($req);
        } finally {
            Http::assertSentCount(3); // the fourth call never reached the vendor
        }
    }

    public function test_client_errors_do_not_trip_the_circuit(): void
    {
        Cache::flush();
        Http::fake(['retell.test/*' => Http::response('bad request', 422)]);
        $breaker = new CircuitBreaker(2, 60);
        $retell = $this->retell($breaker);

        for ($i = 0; $i < 4; $i++) {
            try {
                $retell->startCall(new CallRequest('+1', '+2', 'k', 'a'));
            } catch (ProviderException $e) {
                $this->assertFalse($e->retryable);
            }
        }

        $this->assertFalse($breaker->isOpen('provider:retell'));
    }
}
