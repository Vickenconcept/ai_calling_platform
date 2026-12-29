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

    public function test_calls_to_a_number_nobody_answers_are_kept_as_missed_calls(): void
    {
        [, $team] = $this->tenant();
        $number = $this->number($team);

        $this->postJson('/webhooks/voice/fake', ['event' => 'started', 'call_id' => 'in-2', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => $number->e164])->assertOk();

        $call = Call::withoutGlobalScopes()->sole();
        $this->assertSame([$team->id, 'inbound', 'no_answer', 'no_agent_to_answer'], [$call->team_id, $call->direction, $call->outcome, $call->error]);
    }

    public function test_a_caller_who_hangs_up_at_once_is_a_missed_call(): void
    {
        [$user, $team] = $this->tenant();
        $number = $this->answeredNumber($user, $team);

        $event = ['call_id' => 'in-3', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => $number->e164];
        $this->postJson('/webhooks/voice/fake', ['event' => 'started'] + $event)->assertOk();
        $this->postJson('/webhooks/voice/fake', ['event' => 'analyzed', 'duration' => 2, 'analysis' => ['interested' => true]] + $event)->assertOk();

        $this->assertSame('no_answer', Call::withoutGlobalScopes()->sole()->outcome);
    }

    public function test_someone_ringing_back_is_linked_to_our_call_and_their_waiting_retries_end(): void
    {
        [$user, $team] = $this->tenant();
        $number = $this->answeredNumber($user, $team);
        $contact = $this->contact($team, ['phone_e164' => '+14155550123']);
        $campaign = $this->campaign($team, $this->agent($team), $number);
        $campaign->attachContacts([$contact->id]);
        $cc = $campaign->campaignContacts()->withoutGlobalScopes()->sole();
        $cc->update(['status' => 'pending', 'attempts' => 1, 'last_outcome' => 'no_answer', 'next_attempt_at' => now()->addHour()]);
        $outgoing = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'campaign_id' => $campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $contact->id, 'idempotency_key' => 'out-1', 'from_number' => $number->e164, 'to_number' => '+14155550123', 'direction' => 'outbound', 'status' => 'completed', 'outcome' => 'no_answer']);

        $event = ['call_id' => 'in-4', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => $number->e164];
        $this->postJson('/webhooks/voice/fake', ['event' => 'started'] + $event)->assertOk();
        $this->postJson('/webhooks/voice/fake', ['event' => 'analyzed', 'duration' => 90, 'analysis' => ['interested' => true]] + $event)->assertOk();

        $back = Call::withoutGlobalScopes()->where('direction', 'inbound')->sole();
        $this->assertSame($outgoing->id, $back->callback_of_call_id);
        $this->assertSame('completed', $cc->fresh()->status);
        $this->actingAs($user)->get("/{$team->slug}/calling/calls?show=callbacks")->assertInertia(fn ($page) => $page->where('calls.total', 1)->where('counts.callbacks', 1)->where('counts.missed', 0));
    }

    private function answeredNumber($user, $team): PhoneNumber
    {
        $this->grantCredit($team);
        $agent = $this->agent($team);
        $agent->forceFill(['voice_provider' => 'fake', 'provider_agent_id' => 'fake-agent'])->save();
        $number = $this->number($team);
        $number->update(['voice_provider' => 'fake']);
        $this->actingAs($user)->put("/{$team->slug}/calling/numbers/{$number->id}/answering", ['agent_id' => $agent->id])->assertSessionHas('success');

        return $number;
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
