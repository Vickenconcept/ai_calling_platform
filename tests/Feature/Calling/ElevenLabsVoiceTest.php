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
use App\Calling\Support\PlatformSettings;
use App\Calling\Tenancy\TenantContext;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Calling\Voice\VoiceProfileResolver;
use App\Jobs\ConnectNumberJob;
use App\Jobs\MoveAgentsToVoiceJob;
use App\Models\Call;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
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
        config(['calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => 'test-key']]);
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

    public function test_switching_the_voice_adds_a_number_that_was_at_no_voice_service(): void
    {
        Bus::fake([ConnectNumberJob::class]);
        [, $team] = $this->tenant();
        $us = $this->number($team, ['e164' => '+12012579376', 'country' => 'US', 'voice_provider' => null]);

        (new MoveAgentsToVoiceJob('elevenlabs'))->handle(app(AgentPublisher::class), app(TenantContext::class), app(ProviderRegistry::class), app(NumberProvisioner::class));

        $this->assertSame('connecting', $us->refresh()->status);
        Bus::assertDispatched(ConnectNumberJob::class);
    }

    public function test_switching_to_signalwire_ai_takes_back_its_own_numbers_only(): void
    {
        Http::fake(['api.retellai.com/*' => Http::response([])]);
        [, $team] = $this->tenant();
        $own = $this->number($team, ['e164' => '+12012579376', 'country' => 'US', 'telephony_provider' => 'signalwire', 'voice_provider' => 'retell']);
        $other = $this->number($team, ['e164' => '+447700900123', 'country' => 'GB', 'telephony_provider' => 'zernio', 'voice_provider' => 'retell']);

        (new MoveAgentsToVoiceJob('signalwire'))->handle(app(AgentPublisher::class), app(TenantContext::class), app(ProviderRegistry::class), app(NumberProvisioner::class));

        $this->assertNull($own->refresh()->voice_provider);
        $this->assertSame('retell', $other->refresh()->voice_provider);
    }

    public function test_a_male_voice_is_never_spoken_by_the_default_female_voice(): void
    {
        $resolver = app(VoiceProfileResolver::class);

        foreach (collect(config('voice_profiles.profiles'))->where('gender', 'male') as $profile) {
            foreach (['retell', 'signalwire'] as $service) {
                $voice = $resolver->resolve($profile['id'], $service);

                if ($voice->support !== 'unsupported') {
                    $this->assertNotNull($voice->voiceId, "{$profile['label']} on {$service} must name a male voice, not fall back to the default");
                }
            }
        }
    }

    public function test_a_nigerian_library_voice_brought_into_retell_is_used_there_as_a_real_accent(): void
    {
        $resolver = app(VoiceProfileResolver::class);
        $this->assertSame('approximate', $resolver->resolve('ng-english-male', 'retell')->support);

        PlatformSettings::saveImportedRetellVoices(['ng-english-male' => 'custom_voice_abc']);

        $voice = $resolver->resolve('ng-english-male', 'retell');
        $this->assertSame(['custom_voice_abc', 'native'], [$voice->voiceId, $voice->support]);
        $this->assertSame('11labs-Anthony', $resolver->resolve('gb-english-male', 'retell')->voiceId);
    }

    public function test_importing_a_library_voice_into_retell_reuses_one_already_added(): void
    {
        config(['calling.providers.voice_agent.retell.credentials' => ['api_key' => 'test-key']]);
        Http::fake([
            '*/list-voices' => Http::sequence()->push([])->push([['voice_id' => 'custom_voice_1', 'voice_name' => 'Calling · Nigerian']]),
            '*/add-community-voice' => Http::response(['voice_id' => 'custom_voice_1', 'voice_name' => 'Calling · Nigerian', 'provider' => 'elevenlabs', 'gender' => 'male']),
        ]);
        $retell = app(ProviderRegistry::class)->voiceAgent('retell');

        $this->assertSame('custom_voice_1', $retell->importCommunityVoice('elevenlabs', 'abc123', 'Calling · Nigerian', 'owner9'));
        $this->assertSame('custom_voice_1', $retell->importCommunityVoice('elevenlabs', 'abc123', 'Calling · Nigerian', 'owner9'));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/add-community-voice') && $request['public_user_id'] === 'owner9' && $request['provider_voice_id'] === 'abc123');
        Http::assertSentCount(3); // list, add, then only a list the second time
    }

    public function test_the_admin_can_bring_the_local_voices_into_retell_and_a_failed_voice_does_not_stop_the_rest(): void
    {
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.providers.voice_agent.retell.credentials' => ['api_key' => 'test-key'],
        ]);
        Http::fake([
            '*/list-voices' => Http::response([]),
            '*/add-community-voice' => Http::sequence()
                ->push(['message' => 'nope'], 500)
                ->push(['voice_id' => 'custom_voice_2', 'voice_name' => 'x', 'provider' => 'elevenlabs', 'gender' => 'male']),
        ]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->post('/admin/services/voices/import')->assertSessionHasErrors('voices');

        $this->assertSame(['ng-english-male' => 'custom_voice_2'], PlatformSettings::importedRetellVoices());
        $this->actingAs(User::factory()->create())->post('/admin/services/voices/import')->assertNotFound();
    }

    public function test_the_admin_can_remove_an_imported_voice_and_profiles_fall_back(): void
    {
        config(['app.admin_email' => 'boss@example.com']);
        PlatformSettings::saveImportedRetellVoices(['ng-english-male' => 'custom_voice_abc', 'ng-english-female' => 'custom_voice_xyz']);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->delete('/admin/services/voices/custom_voice_abc')->assertRedirect();

        $this->assertSame(['ng-english-female' => 'custom_voice_xyz'], PlatformSettings::importedRetellVoices());
        $this->assertSame('11labs-Anthony', app(VoiceProfileResolver::class)->resolve('ng-english-male', 'retell')->voiceId);
    }

    public function test_the_admin_can_search_the_voice_library_and_add_a_voice_for_a_kind_of_caller(): void
    {
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.providers.voice_agent.retell.credentials' => ['api_key' => 'test-key'],
            'calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => 'el-key'],
        ]);
        Http::fake([
            '*/v1/shared-voices*' => Http::response(['voices' => [
                ['voice_id' => 'v1', 'public_owner_id' => 'own1', 'name' => 'Obinna', 'gender' => 'male', 'accent' => 'nigerian', 'language' => 'en', 'descriptive' => 'upbeat', 'preview_url' => 'https://example.test/a.mp3'],
                ['voice_id' => 'broken'],
            ]]),
            '*/list-voices' => Http::response([]),
            '*/add-community-voice' => Http::response(['voice_id' => 'custom_voice_9', 'voice_name' => 'x', 'provider' => 'elevenlabs', 'gender' => 'male']),
        ]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $found = $this->actingAs($admin)->getJson('/admin/services/voices/search?q=nigerian')->assertOk()->json('voices');
        $this->assertSame(['Obinna'], array_column($found, 'name'));

        $this->actingAs($admin)->post('/admin/services/voices', ['voice_id' => 'v1', 'owner' => 'own1', 'name' => 'Obinna', 'gender' => 'male', 'accent' => 'kenyan en'])->assertSessionHasNoErrors();

        $profile = app(VoiceProfileCatalog::class)->find('custom-custom_voice_9');
        $this->assertSame(['Obinna', 'KE', 'male'], [$profile->label, $profile->region, $profile->gender]);
        $this->assertSame('custom_voice_9', app(VoiceProfileResolver::class)->resolve('custom-custom_voice_9', 'retell')->voiceId);
        $this->assertSame('v1', app(VoiceProfileResolver::class)->resolve('custom-custom_voice_9', 'elevenlabs')->voiceId);

        $this->actingAs($admin)->delete('/admin/services/voices/custom_voice_9')->assertRedirect();
        $this->assertNull(app(VoiceProfileCatalog::class)->find('custom-custom_voice_9'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/add-community-voice') && $r['provider_voice_id'] === 'v1' && $r['public_user_id'] === 'own1');
    }

    public function test_search_needs_the_keys_and_a_voice_needs_its_owner(): void
    {
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.providers.voice_agent.retell.credentials' => ['api_key' => 'test-key'],
            'calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => ''],
        ]);
        Http::fake();
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->post('/admin/services/voices', ['voice_id' => 'v1', 'name' => 'Obinna'])->assertSessionHasErrors('owner');
        $this->actingAs($admin)->getJson('/admin/services/voices/search')->assertOk()->assertJsonPath('voices', []);
        $this->actingAs(User::factory()->create())->getJson('/admin/services/voices/search?q=nigerian')->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_a_removed_starter_voice_is_offered_back_on_the_services_page(): void
    {
        config(['app.admin_email' => 'boss@example.com', 'inertia.ssr.enabled' => false]);
        PlatformSettings::saveImportedRetellVoices(['ng-english-female' => 'custom_voice_xyz', 'ng-pidgin' => 'custom_voice_xyz']);
        $this->tenant();
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->get('/admin/services')->assertOk()->assertInertia(fn ($page) => $page
            ->where('missingStarterVoices', ['Nigerian English (male)']));
    }

    public function test_an_incoming_call_question_must_carry_the_secret_and_is_answered_with_what_we_know(): void
    {
        config([
            'calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => 'xi-test', 'inbound_secret' => 's3cret'],
        ]);
        $body = ['caller_id' => '+2348022222222', 'called_number' => '+2347080629725', 'agent_id' => 'agent_1', 'conversation_id' => 'conv_1', 'call_sid' => 'sid_1'];

        $this->postJson('/webhooks/voice/elevenlabs/inbound', $body)->assertUnauthorized();
        $this->postJson('/webhooks/voice/elevenlabs/inbound', $body, ['X-Inbound-Secret' => 'wrong'])->assertUnauthorized();
        $this->postJson('/webhooks/voice/elevenlabs/inbound', ['caller_id' => '+2348022222222'], ['X-Inbound-Secret' => 's3cret'])->assertStatus(422);

        $this->postJson('/webhooks/voice/elevenlabs/inbound', $body, ['X-Inbound-Secret' => 's3cret'])->assertOk()
            ->assertJsonPath('type', 'conversation_initiation_client_data')
            ->assertJsonPath('dynamic_variables.caller_context', '');

        $this->assertSame(['conv_1', '+2348022222222', '+2347080629725'], array_values($this->provider()->parseInboundRequest($body)));
    }

    public function test_an_agent_only_asks_for_caller_details_once_the_address_and_secret_are_known(): void
    {
        Http::fake(['api.elevenlabs.io/v1/convai/agents/create' => Http::response(['agent_id' => 'agent_1'])]);
        $spec = new AgentSpec('Ada', 'You are Ada.', new ResolvedVoice('us', 'voice_9', 'en-US', 'native'), 'Hi', 'normal');

        $this->provider()->upsertAgent($spec);
        Http::assertSent(fn (Request $r) => ! isset($r['platform_settings']['overrides']));

        config([
            'calling.webhook_base_url' => 'https://calls.example.test',
            'calling.providers.voice_agent.elevenlabs.credentials' => ['api_key' => 'xi-test', 'inbound_secret' => 's3cret'],
        ]);
        $this->provider()->upsertAgent($spec);
        Http::assertSent(fn (Request $r) => ($r['platform_settings']['overrides']['enable_conversation_initiation_client_data_from_webhook'] ?? false) === true
            && $r['platform_settings']['workspace_overrides']['conversation_initiation_client_data_webhook']['url'] === 'https://calls.example.test/webhooks/voice/elevenlabs/inbound'
            && $r['platform_settings']['workspace_overrides']['conversation_initiation_client_data_webhook']['request_headers']['X-Inbound-Secret'] === 's3cret');
    }

    public function test_a_long_list_of_added_voices_fits_in_the_database(): void
    {
        foreach (range(1, 10) as $i) {
            PlatformSettings::addCustomVoice(['id' => "custom_voice_{$i}", 'name' => 'A library voice with a long name', 'gender' => 'female', 'region' => 'Nigeria', 'language' => 'English', 'eleven_id' => str_repeat('e', 20), 'owner' => str_repeat('o', 64)]);
        }

        $this->assertCount(10, PlatformSettings::customVoices());
        // SQLite ignores lengths, so the column itself is checked: MySQL refuses the list in a 255 one.
        $this->assertSame('text', Schema::getColumnType('platform_settings', 'value'));
    }
}
