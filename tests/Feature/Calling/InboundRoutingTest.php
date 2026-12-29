<?php

namespace Tests\Feature\Calling;

use App\Calling\Calls\CallEventProcessor;
use App\Calling\Calls\PromptBuilder;
use App\Calling\Registry\ProviderRegistry;
use App\Models\Agent;
use App\Models\Call;
use App\Models\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class InboundRoutingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private const LINE = '+2347080629725';

    private const CALLER = '+2348011111111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'retell',
            'calling.providers.voice_agent.retell.credentials.api_key' => 'rk',
            'calling.webhook_base_url' => 'https://hooks.example.test',
        ]);
        Cache::flush();
        Http::preventStrayRequests();
    }

    /** The platform's own workspace owns the shared line. */
    private function sharedLine(array $attrs = []): PhoneNumber
    {
        [, $platform] = $this->tenant();

        return $this->number($platform, $attrs + ['e164' => self::LINE, 'shared' => true, 'country' => 'NG', 'voice_provider' => 'retell', 'telephony_provider' => 'africastalking']);
    }

    /** A business that rang the caller from the shared line. */
    private function businessThatCalled(string $business, string $remoteAgent, array $callAttrs = []): Call
    {
        [, $team] = $this->tenant();
        $this->grantCredit($team);
        $agent = $this->agent($team, ['name' => 'Ada', 'business_name' => $business, 'voice_provider' => 'retell', 'provider_agent_id' => $remoteAgent]);
        $contact = $this->contact($team, ['name' => 'Chidi', 'phone_e164' => self::CALLER, 'company' => 'Obi Stores']);

        return Call::withoutGlobalScopes()->create($callAttrs + [
            'team_id' => $team->id, 'agent_id' => $agent->id, 'contact_id' => $contact->id, 'idempotency_key' => 'k-'.$remoteAgent,
            'direction' => 'outbound', 'status' => 'completed', 'from_number' => self::LINE, 'to_number' => self::CALLER,
            'summary' => 'He asked about a fitting on Friday.', 'started_at' => now()->subHours(3),
        ]);
    }

    /** @return array<string, mixed> */
    private function ask(string $to = self::LINE, string $from = self::CALLER, string $key = 'rk'): array
    {
        $body = json_encode(['event' => 'call_inbound', 'call_inbound' => ['call_id' => 'call_in_1', 'agent_id' => 'agent_default', 'from_number' => $from, 'to_number' => $to]]);
        $timestamp = (string) (int) (microtime(true) * 1000);
        $signature = "v={$timestamp},d=".hash_hmac('sha256', $body.$timestamp, $key);

        return [$body, ['X-Retell-Signature' => $signature, 'Content-Type' => 'application/json']];
    }

    private function ringIn(string $to = self::LINE, string $from = self::CALLER, string $key = 'rk')
    {
        [$body, $headers] = $this->ask($to, $from, $key);

        return $this->call('POST', '/webhooks/voice/retell/inbound', [], [], [], $this->serverHeaders($headers), $body);
    }

    /** @param  array<string, string>  $headers */
    private function serverHeaders(array $headers): array
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $server + ['CONTENT_TYPE' => 'application/json'];
    }

    public function test_someone_ringing_back_is_answered_by_the_business_that_called_and_told_about_them(): void
    {
        $this->sharedLine();
        $this->businessThatCalled('Acme Tailors', 'agent_acme');

        $this->ringIn()->assertOk()
            ->assertJsonPath('call_inbound.override_agent_id', 'agent_acme')
            ->assertJsonPath('call_inbound.dynamic_variables.contact_name', 'Chidi')
            ->assertJsonPath('call_inbound.dynamic_variables.company', 'Obi Stores');

        $variables = $this->ringIn()->json('call_inbound.dynamic_variables');
        $this->assertStringContainsString('Acme Tailors called this person', $variables['caller_context']);
        $this->assertStringContainsString('a fitting on Friday', $variables['caller_context']);
        $this->assertStringContainsString('Hello Chidi, thank you for calling Acme Tailors back', $variables['greeting']);
    }

    public function test_when_two_businesses_called_the_same_person_the_latest_one_answers_and_nothing_leaks(): void
    {
        $this->sharedLine();
        $this->businessThatCalled('Acme Tailors', 'agent_acme', ['created_at' => now()->subDays(3)]);
        $this->businessThatCalled('Bright Dental', 'agent_bright', ['summary' => 'Reminder for a cleaning.']);

        $response = $this->ringIn()->assertOk()->assertJsonPath('call_inbound.override_agent_id', 'agent_bright');

        $this->assertStringNotContainsString('Acme', json_encode($response->json()));
        $this->assertStringNotContainsString('fitting', json_encode($response->json()));
    }

    public function test_a_call_that_does_not_count_leaves_the_number_to_answer_by_itself(): void
    {
        $this->sharedLine();
        $this->businessThatCalled('Too Old', 'agent_old', ['created_at' => now()->subDays(20)]);
        $this->businessThatCalled('Just A Test', 'agent_test', ['is_test' => true, 'idempotency_key' => 'k-test']);
        $this->businessThatCalled('Other Line', 'agent_other', ['from_number' => '+2340000000000', 'idempotency_key' => 'k-other']);
        $this->businessThatCalled('Incoming', 'agent_in', ['direction' => 'inbound', 'idempotency_key' => 'k-in']);

        $this->ringIn()->assertOk()->assertExactJson(['call_inbound' => []]);
        $this->assertSame('{"call_inbound":{}}', $this->ringIn()->getContent());
    }

    public function test_a_stranger_on_a_shared_line_gets_the_number_s_own_agent_with_no_caller_details(): void
    {
        $line = $this->sharedLine();
        $this->businessThatCalled('Acme Tailors', 'agent_acme');
        $default = $this->agent($this->tenant()[1], ['voice_provider' => 'retell', 'provider_agent_id' => 'agent_front_desk']);
        $line->update(['team_id' => $default->team_id, 'inbound_agent_id' => $default->id]);

        $response = $this->ringIn(self::LINE, '+2348099999999')->assertOk()->assertJsonPath('call_inbound.override_agent_id', 'agent_front_desk');
        $this->assertNull($response->json('call_inbound.dynamic_variables'));
    }

    public function test_a_workspace_s_own_number_answers_with_its_own_agent_and_knows_its_contacts(): void
    {
        [, $team] = $this->tenant();
        $this->grantCredit($team);
        $agent = $this->agent($team, ['business_name' => 'Solo Clinic', 'voice_provider' => 'retell', 'provider_agent_id' => 'agent_solo']);
        $this->number($team, ['e164' => self::LINE, 'voice_provider' => 'retell', 'inbound_agent_id' => $agent->id, 'country' => 'NG']);
        $this->contact($team, ['name' => 'Ngozi', 'phone_e164' => self::CALLER]);
        // Another business that happened to call this person from a shared line must not matter here.
        $this->businessThatCalled('Elsewhere', 'agent_elsewhere', ['from_number' => '+2349999999999']);

        $this->ringIn()->assertOk()
            ->assertJsonPath('call_inbound.override_agent_id', 'agent_solo')
            ->assertJsonPath('call_inbound.dynamic_variables.contact_name', 'Ngozi');
        $this->ringIn(self::LINE, '+2348077777777')->assertOk()->assertJsonPath('call_inbound.override_agent_id', 'agent_solo')
            ->assertJsonMissingPath('call_inbound.dynamic_variables');
    }

    public function test_when_the_business_that_called_last_has_no_agent_any_more_the_caller_is_not_given_to_an_older_one(): void
    {
        $line = $this->sharedLine();
        $this->businessThatCalled('Acme Tailors', 'agent_acme', ['created_at' => now()->subDays(5)]);
        $gone = $this->businessThatCalled('Bright Dental', 'agent_bright');
        $default = $this->agent($this->tenant()[1], ['voice_provider' => 'retell', 'provider_agent_id' => 'agent_front_desk']);
        $line->update(['team_id' => $default->team_id, 'inbound_agent_id' => $default->id]);

        // Deleted, as the Agents page does: its calls stay, with no agent.
        $gone->agent->delete();
        $response = $this->ringIn()->assertOk()->assertJsonPath('call_inbound.override_agent_id', 'agent_front_desk');
        $this->assertNull($response->json('call_inbound.dynamic_variables'));
        $this->assertStringNotContainsString('Acme', json_encode($response->json()));
    }

    public function test_an_agent_that_is_not_published_does_not_answer_and_with_no_default_the_number_decides(): void
    {
        $this->sharedLine();
        $call = $this->businessThatCalled('Bright Dental', 'agent_bright');
        $call->agent->update(['status' => 'draft']);

        $this->assertSame('{"call_inbound":{}}', $this->ringIn()->getContent());
    }

    public function test_requests_that_are_not_from_the_voice_service_are_refused(): void
    {
        $this->sharedLine();

        $this->ringIn(self::LINE, self::CALLER, 'wrong-key')->assertUnauthorized();
        $this->postJson('/webhooks/voice/retell/inbound', ['event' => 'call_inbound'])->assertUnauthorized();
        $this->postJson('/webhooks/voice/fake/inbound', [])->assertNotFound();
        $this->postJson('/webhooks/voice/nonsense/inbound', [])->assertNotFound();
    }

    public function test_an_agent_that_cannot_be_reached_never_stops_the_call(): void
    {
        $this->sharedLine();
        $call = $this->businessThatCalled('Acme Tailors', 'agent_acme');
        // Its agent lives at another service that is not set up, so there is no copy to answer with.
        $call->agent->forceFill(['voice_provider' => 'elevenlabs'])->save();

        $this->ringIn()->assertOk()->assertJsonPath('call_inbound', []);
    }

    public function test_the_call_is_recorded_under_the_business_that_was_matched_with_the_person(): void
    {
        $line = $this->sharedLine();
        $earlier = $this->businessThatCalled('Acme Tailors', 'agent_acme');
        $this->ringIn()->assertOk();

        $voice = app(ProviderRegistry::class)->voiceAgentFor(null, 'retell');
        $event = $voice->parseWebhook(['event' => 'call_started', 'call' => [
            'call_id' => 'call_in_1', 'direction' => 'inbound', 'from_number' => self::CALLER, 'to_number' => self::LINE, 'call_status' => 'ongoing',
        ]]);
        app(CallEventProcessor::class)->process($event);

        $recorded = Call::withoutGlobalScopes()->where('provider_call_id', 'call_in_1')->sole();
        $this->assertSame([$earlier->team_id, $earlier->agent_id, $earlier->contact_id, 'inbound'], [$recorded->team_id, $recorded->agent_id, $recorded->contact_id, $recorded->direction]);
        $this->assertNotSame($line->team_id, $recorded->team_id);
        $this->assertSame(self::CALLER, $recorded->to_number);
    }

    public function test_a_shared_line_call_nobody_can_place_is_not_recorded(): void
    {
        $this->sharedLine();
        $voice = app(ProviderRegistry::class)->voiceAgentFor(null, 'retell');
        $event = $voice->parseWebhook(['event' => 'call_started', 'call' => [
            'call_id' => 'call_in_2', 'direction' => 'inbound', 'from_number' => '+2348055555555', 'to_number' => self::LINE, 'call_status' => 'ongoing',
        ]]);

        app(CallEventProcessor::class)->process($event);

        $this->assertSame(0, Call::withoutGlobalScopes()->where('provider_call_id', 'call_in_2')->count());
    }

    public function test_the_sync_command_tells_the_voice_service_where_to_ask_for_every_connected_number(): void
    {
        $this->sharedLine();
        $this->sharedLine(['e164' => '+2347000000001', 'voice_provider' => null, 'status' => 'connecting']);
        Http::fake(['api.retellai.com/update-phone-number/*' => Http::response([])]);

        $this->artisan('calling:sync-inbound')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/update-phone-number/'.self::LINE)
            && $r['inbound_webhook_url'] === 'https://hooks.example.test/webhooks/voice/retell/inbound');
    }

    public function test_the_sync_command_needs_a_public_address(): void
    {
        config(['calling.webhook_base_url' => null]);

        $this->artisan('calling:sync-inbound')->assertFailed();
    }

    public function test_an_agent_keeps_a_placeholder_for_what_it_knows_about_the_caller(): void
    {
        $agent = new Agent(['name' => 'Ada', 'business_name' => 'Acme', 'personality' => 'friendly']);

        $this->assertStringContainsString('{{caller_context}}', app(PromptBuilder::class)->build($agent));
    }
}
