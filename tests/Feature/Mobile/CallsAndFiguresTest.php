<?php

namespace Tests\Feature\Mobile;

use App\Models\Call;
use App\Models\UsageEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

class CallsAndFiguresTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        $this->travelTo('2026-12-30 11:30:00'); // a Wednesday, 12:30 in Lagos
    }

    public function test_calls_are_listed_newest_first_a_page_at_a_time(): void
    {
        [$user, $team] = $this->tenant();
        [, $other] = $this->tenant();
        $this->signInOnPhone($user);
        $contact = $this->contact($team, ['name' => 'Chinedu Okafor', 'phone_e164' => '+2348035550192']);
        $waiting = $this->pastCall($team, ['contact_id' => $contact->id, 'outcome' => 'callback_requested', 'summary' => 'Wants a quote for an implant. Call today.']);
        $missed = $this->pastCall($team, ['direction' => 'outbound', 'outcome' => 'no_answer', 'to_number' => '+2348052223344', 'duration_seconds' => 12]);
        $booked = $this->pastCall($team, ['outcome' => 'appointment_booked', 'to_number' => '+2348060000000']);
        $this->pastCall($team, ['is_test' => true]);
        $this->pastCall($team, ['status' => 'in_progress']);
        $this->pastCall($other);

        $first = $this->getJson($this->at($team, 'calls?limit=2'))->assertOk()->assertJsonPath('attentionCount', 1)
            ->assertJsonPath('items.0.id', (string) $booked->id)->assertJsonPath('items.0.outcome', 'booked')
            ->assertJsonPath('items.1.outcome', 'missed')->assertJsonPath('items.1.length', 0)->assertJsonPath('items.1.direction', 'out');
        $this->getJson($this->at($team, 'calls?limit=2&cursor='.$first->json('nextCursor')))->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('nextCursor', null)
            ->assertJsonPath('items.0.name', 'Chinedu Okafor')->assertJsonPath('items.0.outcome', 'attention')->assertJsonPath('items.0.detail', 'Wants a quote for an implant.');

        foreach (['filter=attention' => $waiting, 'filter=out' => $missed, 'search=chinedu' => $waiting, 'search=implant' => $waiting, 'search=0805%20222' => $missed] as $query => $call) {
            $this->getJson($this->at($team, "calls?{$query}"))->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $call->id);
        }
    }

    public function test_a_call_that_was_dealt_with_stops_waiting_for_everyone(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $call = $this->pastCall($team, ['urgent' => true]);

        $this->getJson('/api/mobile/v1/me')->assertJsonPath('workspaces.0.waitingCount', 1);
        $this->patchJson($this->at($team, "calls/{$call->id}"), ['handled' => true])->assertOk()->assertJsonPath('handled', true)->assertJsonPath('outcome', 'attention');
        $this->assertSame($user->id, $call->refresh()->handled_by);
        $this->getJson($this->at($team, 'calls?filter=attention'))->assertJsonPath('attentionCount', 0)->assertJsonCount(0, 'items');
        $this->patchJson($this->at($team, "calls/{$call->id}"), ['handled' => false])->assertJsonPath('handled', false);
    }

    public function test_the_transcript_follows_the_recording(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $call = $this->pastCall($team, ['transcript' => "Agent: Good morning.\nUser: Hi,\nhow much is it?", 'turn_times' => [3, 11]]);

        $this->getJson($this->at($team, "calls/{$call->id}"))->assertOk()->assertJsonPath('transcriptTimed', true)->assertJsonPath('hasRecording', false)
            ->assertJsonPath('transcript', [['from' => 'ai', 'at' => 3, 'text' => 'Good morning.'], ['from' => 'caller', 'at' => 11, 'text' => "Hi,\nhow much is it?"]]);
        $call->update(['turn_times' => null]);
        $this->getJson($this->at($team, "calls/{$call->id}"))->assertJsonPath('transcriptTimed', false)->assertJsonPath('transcript.0.at', 0);
        $this->getJson($this->at($team, "calls/{$call->id}/recording"))->assertNotFound();
        [, $other] = $this->tenant();
        $this->getJson($this->at($team, 'calls/'.$this->pastCall($other)->id))->assertNotFound();
    }

    public function test_a_recording_plays_through_our_own_address_with_its_shape(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $call = $this->pastCall($team, ['recording_url' => 'https://files.vendor.test/a.wav']);
        // Quiet for the first half, loud for the second.
        $sound = str_repeat(pack('v', 1000), 6200).str_repeat(pack('v', 20000), 6200);
        $wav = 'RIFF'.pack('V', 36 + strlen($sound)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($sound)).$sound;
        Http::fake(fn ($request) => $request->hasHeader('Range')
            ? Http::response(substr($wav, 0, 10), 206, ['Content-Range' => 'bytes 0-9/'.strlen($wav), 'Content-Length' => '10'])
            : Http::response($wav));

        $link = $this->getJson($this->at($team, "calls/{$call->id}/recording"))->assertOk()->assertJsonCount(62, 'waveform')
            ->assertJsonPath('waveform.0', 0.05)->assertJsonPath('waveform.61', 1)->json('url');
        $this->assertStringNotContainsString('vendor', $link);
        $this->withoutToken();
        $part = $this->get($link, ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-9/'.strlen($wav));
        $this->assertSame(substr($wav, 0, 10), $part->streamedContent());
        $this->get(str_replace("recordings/{$call->id}", 'recordings/'.($call->id + 1), $link))->assertNotFound();
        $this->travel(2)->hours();
        $this->get($link)->assertNotFound();
    }

    public function test_answering_in_the_app_says_it_is_not_ready(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $this->postJson($this->at($team, 'calls/1/answer'))->assertServiceUnavailable()->assertJsonPath('error.code', 'unavailable');
        $this->postJson('/api/mobile/v1/voice/token')->assertServiceUnavailable();
    }

    public function test_the_home_screen_counts_by_the_workspaces_own_clock(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $this->pastCall($team, ['created_at' => '2026-12-29 23:30:00']); // half past midnight in Lagos: today
        $this->pastCall($team, ['created_at' => '2026-12-30 09:10:00', 'urgent' => true]);
        $this->pastCall($team, ['created_at' => '2026-12-30 09:50:00', 'outcome' => 'no_answer']);
        $this->pastCall($team, ['created_at' => '2026-12-29 12:00:00', 'outcome' => 'no_answer']);
        $next = $this->appointment($team, ['starts_at' => '2026-12-30 15:15:00']);
        $this->appointment($team, ['starts_at' => '2026-12-30 08:00:00']);

        $home = $this->getJson($this->at($team, 'dashboard'))->assertOk()
            ->assertJsonPath('today.calls', 3)->assertJsonPath('today.answeredRate', 67)->assertJsonPath('today.answeredRateChange', 67)
            ->assertJsonPath('waitingCount', 1)->assertJsonCount(1, 'waiting')->assertJsonPath('upcomingAppointments', 1)
            ->assertJsonCount(1, 'nextAppointments')->assertJsonPath('nextAppointments.0.id', (string) $next->id)->assertJsonPath('nextAppointments.0.start', 975)->json();
        $this->assertSame([0, 12], [$home['today']['byHour'][0]['hour'], end($home['today']['byHour'])['hour']]);
        $this->assertSame(3, array_sum(array_column($home['today']['byHour'], 'calls')));
    }

    public function test_the_figures_add_up(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $agent = $this->agent($team);
        foreach (['appointment_booked', 'interested', 'no_answer'] as $outcome) {
            $this->pastCall($team, ['outcome' => $outcome, 'agent_id' => $agent->id, 'duration_seconds' => 60]);
        }
        UsageEntry::withoutGlobalScopes()->create(['team_id' => $team->id, 'type' => 'call_minutes', 'quantity' => 3, 'amount_cents' => -60]);

        $figures = $this->getJson($this->at($team, 'analytics?period=week'))->assertOk()->assertJsonPath('calls', 3)->assertJsonPath('answerRate', 66.7)
            ->assertJsonPath('booked', 1)->assertJsonPath('talkSeconds', 120)->assertJsonPath('spent.amount', 60)->assertJsonPath('costPerCall.amount', 20)
            ->assertJsonPath('estimatedRevenue', null)->assertJsonPath('agents.0.successRate', 100)->assertJsonCount(11, 'answeredByHour')
            ->assertJsonPath('from', '2026-12-24')->assertJsonPath('to', '2026-12-30')->json();
        $this->assertSame(100, array_sum($figures['outcomes']));
        $this->getJson($this->at($team, 'analytics?period=last-month'))->assertJsonPath('from', '2026-11-01')->assertJsonPath('to', '2026-11-30')->assertJsonPath('calls', 0);
        $this->getJson($this->at($team, 'analytics?period=year'))->assertUnprocessable();
    }

    public function test_the_bill_is_minutes_times_rate(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $this->grantCredit($team, 1000);
        foreach ([['outbound', 2, -40], ['outbound', 3, -60], ['outbound', 1, -25], ['inbound', 4, -80]] as [$direction, $minutes, $cents]) {
            UsageEntry::withoutGlobalScopes()->create(['team_id' => $team->id, 'type' => 'call_minutes', 'quantity' => $minutes, 'amount_cents' => $cents, 'call_id' => $this->pastCall($team, ['direction' => $direction])->id]);
        }

        $bill = $this->getJson($this->at($team, 'billing'))->assertOk()->assertJsonPath('credit', ['amount' => 795, 'currency' => 'USD'])->assertJsonPath('creditIsLow', false)
            ->assertJsonPath('month', '2026-12')->assertJsonPath('total.amount', 205)->assertJsonCount(3, 'usage')->json();
        foreach ($bill['usage'] as $line) {
            $this->assertSame($line['cost']['amount'], $line['minutes'] * $line['rate']['amount']);
        }
        $this->assertGreaterThan(0, $bill['estimatedCallsLeft']);
    }

    public function test_the_assistant_answers_everyday_questions_from_the_records(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $contact = $this->contact($team, ['name' => 'Amara Nwachukwu', 'phone_e164' => '+2348035550192']);
        $call = $this->pastCall($team, ['contact_id' => $contact->id, 'urgent' => true]);
        $this->appointment($team, ['name' => 'Amara Nwachukwu', 'phone' => $contact->phone_e164, 'starts_at' => '2026-12-31 09:00:00']);
        [, $other] = $this->tenant();
        $this->pastCall($other, ['urgent' => true]);
        $ask = fn (string $text) => $this->postJson($this->at($team, 'assistant/messages'), ['conversationId' => null, 'text' => $text])->assertOk()->json('message');

        $waiting = $ask('Who needs a call back?');
        $this->assertSame(['1 caller is waiting for a person:', [(string) $call->id]], [$waiting['text'], array_column($waiting['calls'], 'id')]);
        $this->assertSame('calls', $waiting['link']['target']);
        $this->assertStringContainsString('Thu 31 Dec, 10:00 AM: Amara Nwachukwu', $ask('What appointments do I have tomorrow?')['text']);
        $free = $ask('Free times tomorrow')['text'];
        $this->assertStringContainsString('9:00 AM, 9:30 AM, 10:30 AM', $free);
        $this->assertStringContainsString('Next appointment', $ask('Tell me about Amara')['text']);
        foreach (['Any missed calls?', 'Cancelled appointments', 'How are my campaigns doing?', 'How much credit is left?', 'Who is on Do Not Call?', 'How are we doing today?'] as $question) {
            $this->assertNotSame('', $ask($question)['text']);
        }
        $this->assertSame(2, Call::withoutGlobalScopes()->whereNull('handled_at')->count());
        $this->postJson($this->at($team, 'assistant/messages'), ['text' => str_repeat('a', 301)])->assertUnprocessable();
    }
}
