<?php

namespace Tests\Feature\Calling;

use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Models\Call;
use App\Models\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class InboundCallTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    public function test_an_incoming_call_to_an_answered_number_is_recorded_once_for_its_workspace(): void
    {
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $agent->forceFill(['voice_provider' => 'fake', 'provider_agent_id' => 'fake-agent'])->save();
        $number = $this->number($team);
        $number->update(['voice_provider' => 'fake']);

        $this->actingAs($user)->put("/{$team->slug}/calling/numbers/{$number->id}/answering", ['agent_id' => $agent->id])->assertSessionHas('success');
        $this->assertSame('fake-agent', FakeVoiceAgentProvider::$inbound[$number->e164]);

        $event = ['call_id' => 'in-1', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => $number->e164];
        $this->postJson('/webhooks/voice/fake', ['event' => 'started'] + $event)->assertOk();
        $this->postJson('/webhooks/voice/fake', ['event' => 'analyzed', 'duration' => 60, 'analysis' => ['opted_out' => true]] + $event)->assertOk();

        $call = Call::withoutGlobalScopes()->sole();
        $this->assertSame([$team->id, 'inbound', '+14155550123', 'opted_out'], [$call->team_id, $call->direction, $call->to_number, $call->outcome]);
        $this->assertDatabaseHas('suppressions', ['team_id' => $team->id, 'phone_e164' => '+14155550123']);
    }

    public function test_the_agents_page_opens_before_the_voice_provider_has_a_key(): void
    {
        [$user, $team] = $this->tenant();
        config(['calling.default_voice_provider' => 'retell']);

        $this->actingAs($user)->get("/{$team->slug}/calling/agents")->assertOk();
    }

    public function test_calls_to_a_number_nobody_answers_are_ignored(): void
    {
        [, $team] = $this->tenant();
        $number = $this->number($team);

        $this->postJson('/webhooks/voice/fake', ['event' => 'started', 'call_id' => 'in-2', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => $number->e164])->assertOk();

        $this->assertDatabaseCount('calls', 0);
    }

    public function test_another_workspaces_agent_cannot_be_put_on_a_number(): void
    {
        [$user, $team] = $this->tenant();
        [, $otherTeam] = $this->tenant();
        $number = $this->number($team);
        $foreign = $this->agent($otherTeam);

        $this->actingAs($user)->put("/{$team->slug}/calling/numbers/{$number->id}/answering", ['agent_id' => $foreign->id])->assertNotFound();

        $this->assertNull(PhoneNumber::withoutGlobalScopes()->find($number->id)->inbound_agent_id);
    }
}
