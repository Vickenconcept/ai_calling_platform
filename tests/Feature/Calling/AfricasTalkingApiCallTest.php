<?php

namespace Tests\Feature\Calling;

use App\Calling\Calls\CallPlacer;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Numbers\NumberProvisioner;
use App\Models\Call;
use App\Models\PhoneNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AfricasTalkingApiCallTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.default_voice_provider' => 'retell',
            'calling.providers.voice_agent.retell.credentials.api_key' => 'rk',
            'calling.providers.telephony.africastalking.credentials.api_key' => 'at-key',
            'calling.providers.telephony.africastalking.options.username' => 'myapp',
            'calling.providers.telephony.africastalking.options.sip_host' => null,
        ]);
        Cache::flush();
        Http::preventStrayRequests();
    }

    /** @return array{0: Call, 1: PhoneNumber} */
    private function queuedCall(): array
    {
        [, $team] = $this->tenant();
        $number = $this->number($team, ['e164' => '+2347080629725', 'telephony_provider' => 'africastalking', 'country' => 'NG', 'voice_provider' => 'retell', 'source' => 'byo']);
        $agent = $this->agent($team, ['voice_provider' => 'retell', 'provider_agent_id' => 'agent_r1', 'status' => 'published']);
        $call = Call::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'agent_id' => $agent->id, 'idempotency_key' => 'k1', 'direction' => 'outbound', 'status' => CallStatus::Queued->value,
            'from_number' => $number->e164, 'to_number' => '+2348011111111', 'telephony_provider' => 'africastalking',
        ]);

        return [$call, $number];
    }

    public function test_a_call_is_registered_with_retell_then_rung_by_africas_talking(): void
    {
        Http::fake([
            'api.retellai.com/v2/register-phone-call' => Http::response(['call_id' => 'call_abc']),
            'voice.africastalking.com/call' => Http::response(['entries' => [['phoneNumber' => '+2348011111111', 'status' => 'Queued', 'sessionId' => 'ATVId_1']]]),
        ]);
        [$call] = $this->queuedCall();

        $this->assertTrue(app(CallPlacer::class)->place($call));

        $call->refresh();
        $this->assertSame('call_abc', $call->provider_call_id);
        $this->assertSame(CallStatus::Dialing->value, $call->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v2/register-phone-call') && $r['agent_id'] === 'agent_r1' && $r['direction'] === 'outbound');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/call') && $r->hasHeader('apiKey', 'at-key')
            && $r['username'] === 'myapp' && $r['from'] === '+2347080629725' && $r['to'] === '+2348011111111');
        $this->assertSame('sip:call_abc@sip.retellai.com', Cache::get('calling:africastalking:bridge:ATVId_1')['sip_uri']);
    }

    public function test_when_the_person_answers_the_call_is_connected_to_the_agent(): void
    {
        Http::fake([
            'api.retellai.com/v2/register-phone-call' => Http::response(['call_id' => 'call_abc']),
            'voice.africastalking.com/call' => Http::response(['entries' => [['status' => 'Queued', 'sessionId' => 'ATVId_1']]]),
        ]);
        [$call] = $this->queuedCall();
        app(CallPlacer::class)->place($call);

        $answer = $this->post('/webhooks/africastalking/voice', ['sessionId' => 'ATVId_1', 'isActive' => '1', 'direction' => 'Outbound']);

        $answer->assertOk();
        $this->assertStringContainsString('<Dial phoneNumbers="sip:call_abc@sip.retellai.com" callerId="+2347080629725"', $answer->getContent());
        $this->assertStringContainsString('application/xml', $answer->headers->get('Content-Type'));
    }

    public function test_a_call_that_is_never_answered_is_closed_as_no_answer(): void
    {
        Http::fake([
            'api.retellai.com/v2/register-phone-call' => Http::response(['call_id' => 'call_abc']),
            'voice.africastalking.com/call' => Http::response(['entries' => [['status' => 'Queued', 'sessionId' => 'ATVId_1']]]),
        ]);
        [$call] = $this->queuedCall();
        app(CallPlacer::class)->place($call);

        $this->post('/webhooks/africastalking/voice', ['sessionId' => 'ATVId_1', 'isActive' => '0'])->assertOk();

        $call->refresh();
        $this->assertSame(CallStatus::Completed->value, $call->status);
        $this->assertSame('no_answer', $call->outcome);
    }

    public function test_a_callback_for_a_call_we_did_not_place_is_rejected(): void
    {
        $response = $this->post('/webhooks/africastalking/voice', ['sessionId' => 'guessed', 'isActive' => '1']);

        $this->assertStringContainsString('<Reject/>', $response->getContent());
        $this->assertStringNotContainsString('<Dial', $response->getContent());
    }

    public function test_a_refused_call_fails_with_the_reason_instead_of_hanging(): void
    {
        Http::fake([
            'api.retellai.com/v2/register-phone-call' => Http::response(['call_id' => 'call_abc']),
            'voice.africastalking.com/call' => Http::response(['entries' => [['status' => 'Insufficient Balance', 'errorMessage' => 'InsufficientBalance']]]),
        ]);
        [$call] = $this->queuedCall();

        try {
            app(CallPlacer::class)->place($call);
            $this->fail('A refused call did not raise an error.');
        } catch (ProviderException $e) {
            $this->assertStringContainsString('InsufficientBalance', $e->getMessage());
        }
        $this->assertNull($call->refresh()->provider_call_id);
    }

    public function test_a_number_added_with_the_api_key_goes_live_without_a_sip_trunk(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->post('/admin/numbers/register', ['telephony_provider' => 'africastalking', 'e164' => '07080629725'])->assertSessionHasNoErrors();

        $number = PhoneNumber::withoutGlobalScopes()->where('e164', '+2347080629725')->firstOrFail();
        $this->assertSame('active', $number->status);
        $this->assertSame('retell', $number->voice_provider);
        $this->assertNull($number->sip_reference);
    }

    public function test_a_number_on_the_sip_trunk_is_imported_without_a_login_and_into_the_chosen_voice_service(): void
    {
        config([
            'calling.default_voice_provider' => 'elevenlabs',
            'calling.providers.voice_agent.elevenlabs.credentials.api_key' => 'ek',
            'calling.providers.telephony.africastalking.options.username' => null,
            'calling.providers.telephony.africastalking.options.sip_host' => 'ng.sip.africastalking.com',
            'calling.providers.telephony.africastalking.options.sip_transport' => 'UDP',
        ]);
        Http::fake(['api.retellai.com/import-phone-number' => Http::response([])]);
        [, $team] = $this->tenant();
        $number = $this->number($team, ['e164' => '+2347080629725', 'telephony_provider' => 'africastalking', 'country' => 'NG', 'status' => 'connecting', 'source' => 'byo', 'provider_number_id' => '+2347080629725']);

        app(NumberProvisioner::class)->connect($number, 'retell');

        $this->assertSame(['active', 'retell', 'at-+2347080629725'], [$number->refresh()->status, $number->voice_provider, $number->sip_reference]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/import-phone-number')
            && $r['phone_number'] === '+2347080629725' && $r['termination_uri'] === 'ng.sip.africastalking.com' && $r['transport'] === 'UDP'
            && ! isset($r['sip_trunk_auth_username']) && ! isset($r['sip_trunk_auth_password']));
        Http::assertSentCount(1);
    }
}
