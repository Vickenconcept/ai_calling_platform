<?php

namespace Tests\Feature\Calling;

use App\Calling\Data\AgentRef;
use App\Calling\Data\AgentSpec;
use App\Calling\Data\CallRequest;
use App\Calling\Data\ResolvedVoice;
use App\Calling\Registry\ProviderRegistry;
use App\Jobs\MoveAgentsToVoiceJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SignalWireVoiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.webhook_base_url' => 'https://app.example.com',
            'calling.providers.voice_agent.signalwire.credentials' => ['project_id' => 'p', 'api_token' => 't', 'signing_key' => null],
            'calling.providers.voice_agent.signalwire.options' => ['space' => 'x.signalwire.com', 'default_voice' => 'elevenlabs.rachel'],
        ]);
    }

    private function provider()
    {
        return app(ProviderRegistry::class)->voiceAgent('signalwire');
    }

    /** The same address and password the call was sent with. */
    private function reportHeaders(): array
    {
        $password = substr(hash_hmac('sha256', 'signalwire-report', 't'), 0, 32);

        return ['Authorization' => 'Basic '.base64_encode("signalwire:{$password}")];
    }

    private function publishedAgent($team)
    {
        $ref = $this->provider()->upsertAgent(new AgentSpec('Ada', 'You are Ada for {{company}}.', new ResolvedVoice('us-english-female', null, 'en-US', 'native'), 'Hi {{contact_name}}, this is Ada.'));

        return $this->agent($team, ['voice_provider' => 'signalwire', 'provider_agent_id' => $ref->agentId, 'provider_refs' => $ref->extra]);
    }

    public function test_publishing_an_agent_keeps_its_instructions_without_calling_signalwire(): void
    {
        Http::preventStrayRequests();

        $ref = $this->provider()->upsertAgent(new AgentSpec('Ada', 'Be kind.', new ResolvedVoice('us-english-female', null, 'en-US', 'native'), null));
        $again = $this->provider()->upsertAgent(new AgentSpec('Ada', 'Be brief.', new ResolvedVoice('us-english-female', null, 'en-US', 'native'), null), new AgentRef($ref->agentId));

        $this->assertSame($ref->agentId, $again->agentId);
        $this->assertSame(['Be brief.', 'elevenlabs.rachel'], [$again->extra['ai']['prompt'], $again->extra['ai']['voice']]);
    }

    public function test_a_call_carries_the_agents_instructions_and_where_to_report_back(): void
    {
        Http::fake(['*/api/calling/calls' => Http::response(['id' => 'call-9'])]);
        [, $team] = $this->tenant();
        $agent = $this->publishedAgent($team);

        $handle = $this->provider()->startCall(new CallRequest('+12012579376', '+18775791112', 'k1', $agent->provider_agent_id, ['contact_name' => 'Chidi', 'company' => 'Acme'], [], 120));

        $this->assertSame('call-9', $handle->callId);
        Http::assertSent(function (Request $r) {
            $ai = $r['params']['swml']['sections']['main'][0]['ai'] ?? [];

            return $r['command'] === 'dial'
                && $r['params']['to'] === '+18775791112'
                && $ai['prompt']['text'] === 'You are Ada for Acme.'
                && $ai['params']['static_greeting'] === 'Hi Chidi, this is Ada.'
                && $ai['params']['hard_stop_time'] === '120s'
                && str_contains($ai['post_prompt_url'], '@app.example.com/webhooks/voice/signalwire')
                && str_contains($r['params']['status_url'], '/webhooks/voice/signalwire');
        });
    }

    public function test_a_call_for_an_agent_never_published_here_is_refused_before_dialing(): void
    {
        Http::preventStrayRequests();
        $this->expectExceptionMessage('has not been published');

        $this->provider()->startCall(new CallRequest('+12012579376', '+18775791112', 'k1', 'sw_unknown'));
    }

    public function test_reports_without_the_password_are_rejected(): void
    {
        $this->postJson('/webhooks/voice/signalwire', ['action' => 'post_conversation', 'call_id' => 'c1'])->assertUnauthorized();
        $this->postJson('/webhooks/voice/signalwire', ['action' => 'post_conversation', 'call_id' => 'c1'], ['Authorization' => 'Basic '.base64_encode('signalwire:guess')])->assertUnauthorized();

        $this->assertDatabaseCount('provider_events', 0);
    }

    public function test_a_call_nobody_answered_ends_as_no_answer(): void
    {
        [, $team] = $this->tenant();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'idempotency_key' => 'a', 'to_number' => '+18775791112', 'status' => 'dialing', 'provider_call_id' => 'c1']);

        $this->postJson('/webhooks/voice/signalwire', ['event_type' => 'calling.call.state', 'params' => [
            'call_id' => 'c1', 'call_state' => 'ended', 'answer_time' => 0, 'end_time' => 1700000030000, 'end_reason' => 'noAnswer',
        ]], $this->reportHeaders())->assertOk();

        $this->assertSame('no_answer', $call->fresh()->outcome);
    }

    public function test_the_end_of_call_report_fills_in_the_call(): void
    {
        [, $team] = $this->tenant();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'idempotency_key' => 'b', 'to_number' => '+18775791112', 'status' => 'dialing', 'provider_call_id' => 'c2']);

        $this->postJson('/webhooks/voice/signalwire', [
            'action' => 'post_conversation', 'call_id' => 'c2', 'call_ended_by' => 'caller',
            'call_answer_date' => 1_700_000_000_000_000, 'call_end_date' => 1_700_000_075_000_000,
            'call_log' => [
                ['role' => 'system', 'content' => 'hidden instructions'],
                ['role' => 'assistant', 'content' => 'Hello, this is Ada.'],
                ['role' => 'user', 'content' => 'Yes, tell me more.'],
            ],
            'post_prompt_data' => ['parsed' => [['summary' => 'Wants a demo.', 'interested' => true, 'interest_score' => 80]], 'raw' => '{}'],
        ], $this->reportHeaders())->assertOk();

        $call->refresh();
        $this->assertSame(['completed', 'interested', 80, 75, 'Wants a demo.'], [$call->status, $call->outcome, $call->interest_score, $call->duration_seconds, $call->summary]);
        $this->assertStringContainsString('User: Yes, tell me more.', $call->transcript);
        $this->assertStringNotContainsString('hidden instructions', $call->transcript);
    }

    public function test_the_admin_switches_the_ai_voice_and_agents_outside_nigeria_move_over(): void
    {
        Bus::fake([MoveAgentsToVoiceJob::class]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->put(route('admin.services.voice'), ['voice' => 'signalwire'])->assertSessionHasNoErrors();

        $this->assertSame('signalwire', config('calling.default_voice_provider'));
        Bus::assertDispatched(MoveAgentsToVoiceJob::class, fn ($job) => $job->voice === 'signalwire');
    }

    public function test_a_voice_without_keys_cannot_be_chosen(): void
    {
        config(['calling.providers.voice_agent.signalwire.options' => []]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->put(route('admin.services.voice'), ['voice' => 'signalwire'])->assertSessionHasErrors('voice');

        $this->assertNotSame('signalwire', config('calling.default_voice_provider'));
    }

    public function test_moving_agents_leaves_nigerian_workspaces_alone(): void
    {
        config(['calling.default_voice_provider' => 'signalwire']);
        [, $abroad] = $this->tenant();
        [, $nigeria] = $this->tenant();
        CallingSetting::forTeam($nigeria->id)->forceFill(['country' => 'NG'])->save();
        $moved = $this->agent($abroad, ['voice_provider' => 'fake', 'provider_agent_id' => 'old-1', 'provider_refs' => ['llm_id' => 'x']]);
        $stays = $this->agent($nigeria, ['voice_provider' => 'fake', 'provider_agent_id' => 'old-2']);

        dispatch_sync(new MoveAgentsToVoiceJob('signalwire'));

        $this->assertSame('signalwire', $moved->fresh()->voice_provider);
        $this->assertStringStartsWith('sw_', $moved->fresh()->provider_agent_id);
        $this->assertSame(['fake', 'old-2'], [$stays->fresh()->voice_provider, $stays->fresh()->provider_agent_id]);
    }
}
