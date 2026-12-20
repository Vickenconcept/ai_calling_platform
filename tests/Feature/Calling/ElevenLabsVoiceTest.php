<?php

namespace Tests\Feature\Calling;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Calls\CallPlacer;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallRequest;
use App\Calling\Data\ResolvedVoice;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use App\Calling\Voice\VoiceProfileResolver;
use App\Jobs\ConnectNumberJob;
use App\Jobs\MoveAgentsToVoiceJob;
use App\Models\Call;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ElevenLabsVoiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => 'xi-test', 'webhook_secret' => 'whsec']]);
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function provider()
    {
        return app(ProviderRegistry::class)->voiceAgent('elevenlabs');
    }

    public function test_an_agent_is_created_with_its_prompt_voice_greeting_and_answers_to_collect(): void
    {
        Http::fake(['api.elevenlabs.io/v1/convai/agents/create' => Http::response(['agent_id' => 'agent_1'])]);

        $ref = $this->provider()->upsertAgent(new AgentSpec('Ada', 'You are Ada.', new ResolvedVoice('us', 'voice_9', 'en-US', 'native'), 'Hi {{contact_name}}', 'fast', inboundGreeting: 'Hello'));

        $this->assertSame('agent_1', $ref->agentId);
        Http::assertSent(function (Request $r) {
            $config = $r['conversation_config'];

            return $r->hasHeader('xi-api-key', 'xi-test')
                && $config['agent']['prompt']['prompt'] === 'You are Ada.'
                && $config['agent']['first_message'] === '{{greeting}}'
                && $config['agent']['language'] === 'en'
                && $config['tts']['voice_id'] === 'voice_9' && $config['tts']['speed'] === 1.15
                && isset($config['agent']['prompt']['built_in_tools']['end_call'])
                && $config['turn']['speculative_turn'] === true && $config['turn']['turn_eagerness'] === 'normal'
                && isset($r['platform_settings']['data_collection']['opted_out']);
        });
    }

    public function test_a_nigerian_library_voice_is_added_to_the_account_before_an_agent_uses_it(): void
    {
        $voice = 'kRUG5Aq4biseM3kDMqeR';
        Http::fake([
            'api.elevenlabs.io/v1/voices' => Http::response(['voices' => [['voice_id' => 'other']]]),
            'api.elevenlabs.io/v1/voices/add/*' => Http::response(['voice_id' => $voice]),
            'api.elevenlabs.io/v1/convai/agents/create' => Http::response(['agent_id' => 'agent_ng']),
        ]);

        $this->provider()->upsertAgent(new AgentSpec('Ada', 'You are Ada.', new ResolvedVoice('ng-english-female', $voice, 'en', 'unverified'), 'Hi', 'normal'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), "/v1/voices/add/74b06611f47a118234e4370e7fd0c050db329c236cbdb4cd0ed43931fd6878ae/{$voice}"));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/agents/create') && $r['conversation_config']['tts']['voice_id'] === $voice);
    }

    public function test_hausa_is_spoken_on_a_model_that_knows_it(): void
    {
        Http::fake(['api.elevenlabs.io/v1/convai/agents/create' => Http::response(['agent_id' => 'agent_ha'])]);

        $this->provider()->upsertAgent(new AgentSpec('Ada', 'You are Ada.', new ResolvedVoice('ng-hausa', null, 'ha', 'unverified'), 'Hi', 'normal'));

        Http::assertSent(fn (Request $r) => $r['conversation_config']['agent']['language'] === 'ha'
            && $r['conversation_config']['tts']['model_id'] === 'eleven_v3_conversational');
    }

    public function test_an_agent_in_a_language_elevenlabs_refuses_is_made_in_english_instead_of_failing(): void
    {
        Http::fake(['api.elevenlabs.io/v1/convai/agents/create' => Http::sequence()
            ->push(['detail' => 'unsupported language'], 422)
            ->push(['agent_id' => 'agent_en']),
        ]);

        $ref = $this->provider()->upsertAgent(new AgentSpec('Ada', 'You are Ada.', new ResolvedVoice('ng-yoruba', null, 'yo', 'unverified'), 'Hi', 'normal'));

        $this->assertSame('agent_en', $ref->agentId);
        Http::assertSent(fn (Request $r) => $r['conversation_config']['agent']['language'] === 'yo' && $r['conversation_config']['tts']['model_id'] === 'eleven_v4');
        Http::assertSent(fn (Request $r) => $r['conversation_config']['agent']['language'] === 'en' && ! isset($r['conversation_config']['tts']['model_id']));
    }

    public function test_a_call_goes_out_through_the_imported_number_and_returns_the_conversation(): void
    {
        Http::fake([
            'api.elevenlabs.io/v1/convai/phone-numbers' => Http::response([['phone_number' => '+2347080629725', 'phone_number_id' => 'ph_1']]),
            'api.elevenlabs.io/v1/convai/sip-trunk/outbound-call' => Http::response(['success' => true, 'conversation_id' => 'conv_1', 'sip_call_id' => 's']),
        ]);

        $handle = $this->provider()->startCall(new CallRequest('+2347080629725', '+2348011111111', 'k1', 'agent_1', ['greeting' => 'Hi Ada', 'company' => 'Acme']));

        $this->assertSame('conv_1', $handle->callId);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sip-trunk/outbound-call')
            && $r['agent_id'] === 'agent_1' && $r['agent_phone_number_id'] === 'ph_1' && $r['to_number'] === '+2348011111111'
            && $r['async'] === true && $r['conversation_initiation_client_data']['dynamic_variables']['greeting'] === 'Hi Ada');
    }

    public function test_a_call_follows_its_numbers_voice_service_and_the_agent_is_made_there_once(): void
    {
        Http::fake([
            'api.elevenlabs.io/v1/convai/agents/create' => Http::response(['agent_id' => 'agent_el']),
            'api.elevenlabs.io/v1/convai/phone-numbers' => Http::response([['phone_number' => '+12012579376', 'phone_number_id' => 'ph_9']]),
            'api.elevenlabs.io/v1/convai/sip-trunk/outbound-call' => Http::sequence()
                ->push(['success' => true, 'conversation_id' => 'conv_9'])
                ->push(['success' => true, 'conversation_id' => 'conv_10']),
        ]);
        [, $team] = $this->tenant();
        // The agent lives at Retell, but its number was moved to ElevenLabs when the admin switched.
        $number = $this->number($team, ['e164' => '+12012579376', 'telephony_provider' => 'fake', 'voice_provider' => 'elevenlabs']);
        $agent = $this->agent($team, ['voice_provider' => 'retell', 'provider_agent_id' => 'agent_r1']);
        $make = fn (string $key) => Call::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'agent_id' => $agent->id, 'idempotency_key' => $key, 'direction' => 'outbound', 'status' => CallStatus::Queued->value,
            'from_number' => $number->e164, 'to_number' => '+18775791112', 'telephony_provider' => 'fake',
        ]);

        $first = $make('k1');
        $second = $make('k2');
        $this->assertTrue(app(CallPlacer::class)->place($first));
        $this->assertTrue(app(CallPlacer::class)->place($second));

        $this->assertSame('conv_9', $first->fresh()->provider_call_id);
        $this->assertSame('elevenlabs', $first->fresh()->voice_provider);
        $this->assertSame('retell', $agent->fresh()->voice_provider);
        $this->assertSame('agent_r1', $agent->fresh()->provider_agent_id);
        $this->assertSame('agent_el', $agent->fresh()->provider_refs['voices']['elevenlabs']['id']);
        Http::assertSentCount(4); // the agent is created once, then reused
    }

    public function test_the_languages_on_offer_follow_the_voice_services_that_are_in_use(): void
    {
        $registry = app(ProviderRegistry::class);
        $resolver = app(VoiceProfileResolver::class);

        $withElevenLabs = $registry->usableVoiceServices();
        $this->assertContains('elevenlabs', $withElevenLabs);
        $this->assertSame('native', $resolver->bestSupport('ng-yoruba', $withElevenLabs));

        // Taking the service away removes only what it alone could do.
        config(['calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => '']]);
        $without = $registry->usableVoiceServices();
        $this->assertNotContains('elevenlabs', $without);
        $this->assertSame('unsupported', $resolver->bestSupport('ng-yoruba', $without));
        $this->assertNotSame('unsupported', $resolver->bestSupport('ng-english-female', $without));
    }

    public function test_a_carrier_number_is_imported_with_its_sip_details(): void
    {
        Http::fake(['api.elevenlabs.io/v1/convai/phone-numbers' => Http::response(['phone_number_id' => 'ph_2'])]);

        $this->provider()->importNumber('+2347080629725', new SipTrunk('sip:sip.example.test', 'user', 'pass', 'TCP'), new AgentRef('agent_1'));

        Http::assertSent(fn (Request $r) => $r['provider'] === 'sip_trunk' && $r['phone_number'] === '+2347080629725'
            && $r['outbound_trunk_config']['address'] === 'sip.example.test' && $r['outbound_trunk_config']['transport'] === 'tcp'
            && $r['outbound_trunk_config']['credentials']['username'] === 'user' && $r['agent_id'] === 'agent_1');
    }

    public function test_only_reports_carrying_the_right_signature_are_accepted(): void
    {
        $body = '{"type":"post_call_transcription"}';
        $time = time();
        $good = "t={$time},v0=".hash_hmac('sha256', "{$time}.{$body}", 'whsec');

        $this->assertTrue($this->provider()->verifyWebhook(['ElevenLabs-Signature' => $good], $body));
        $this->assertFalse($this->provider()->verifyWebhook(['ElevenLabs-Signature' => "t={$time},v0=".str_repeat('a', 64)], $body));
        $this->assertFalse($this->provider()->verifyWebhook(['ElevenLabs-Signature' => $good], $body.' '));
        $this->assertFalse($this->provider()->verifyWebhook([], $body));
        $old = $time - 7200;
        $this->assertFalse($this->provider()->verifyWebhook(['ElevenLabs-Signature' => "t={$old},v0=".hash_hmac('sha256', "{$old}.{$body}", 'whsec')], $body));
    }

    public function test_the_end_of_call_report_becomes_a_transcript_summary_and_answers(): void
    {
        $event = $this->provider()->parseWebhook(['type' => 'post_call_transcription', 'data' => [
            'conversation_id' => 'conv_1', 'status' => 'done',
            'transcript' => [['role' => 'agent', 'message' => 'Hello'], ['role' => 'user', 'message' => 'Not interested']],
            'metadata' => ['call_duration_secs' => 31, 'termination_reason' => 'user ended the call'],
            'analysis' => ['transcript_summary' => 'Declined.', 'data_collection_results' => ['interested' => ['value' => false], 'opted_out' => ['value' => true]]],
        ]]);

        $this->assertSame(CallEventType::Analyzed, $event->type);
        $this->assertSame('conv_1', $event->callId);
        $this->assertSame(CallStatus::Completed, $event->state->status);
        $this->assertSame(31, $event->state->durationSeconds);
        $this->assertSame('user_hangup', $event->state->disconnectionReason);
        $this->assertSame('Declined.', $event->state->summary);
        $this->assertSame([['role' => 'agent', 'content' => 'Hello'], ['role' => 'user', 'content' => 'Not interested']], $event->state->transcript);
        $this->assertTrue($event->state->analysis['opted_out']);
    }

    public function test_a_call_nobody_answered_is_reported_as_unanswered(): void
    {
        $busy = $this->provider()->parseWebhook(['type' => 'call_initiation_failure', 'data' => ['conversation_id' => 'c2', 'failure_reason' => 'busy']]);
        $silent = $this->provider()->parseWebhook(['type' => 'post_call_transcription', 'data' => ['conversation_id' => 'c3', 'status' => 'done', 'transcript' => [['role' => 'agent', 'message' => 'Hello?']], 'metadata' => ['call_duration_secs' => 20]]]);

        $this->assertSame('dial_busy', $busy->state->disconnectionReason);
        $this->assertSame(CallEventType::Ended, $busy->type);
        $this->assertSame('dial_no_answer', $silent->state->disconnectionReason);
    }

    public function test_switching_the_voice_adds_numbers_to_it_but_leaves_nigerian_ones(): void
    {
        Bus::fake([ConnectNumberJob::class]);
        Http::fake(['api.retellai.com/*' => Http::response([])]);
        [, $team] = $this->tenant();
        $us = $this->number($team, ['e164' => '+12012579376', 'country' => 'US', 'voice_provider' => 'retell']);
        $ng = $this->number($team, ['e164' => '+2347080629725', 'country' => 'NG', 'voice_provider' => 'retell']);
        config(['calling.providers.voice_agent.retell.credentials.api_key' => 'k']);

        (new MoveAgentsToVoiceJob('elevenlabs'))->handle(app(AgentPublisher::class), app(TenantContext::class), app(ProviderRegistry::class), app(NumberProvisioner::class));

        $this->assertNull($us->refresh()->voice_provider);
        $this->assertSame('connecting', $us->status);
        $this->assertSame('retell', $ng->refresh()->voice_provider);
        $this->assertSame('active', $ng->status);
    }
}
