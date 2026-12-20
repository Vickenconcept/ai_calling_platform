<?php

namespace Tests\Feature\Calling;

use App\Calling\Admin\AdminAssistant;
use App\Calling\Admin\AdminCallLookup;
use App\Calling\Admin\CallWatch;
use App\Models\AdminChatMessage;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AdminCallMonitorTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['app.admin_email' => 'boss@example.com', 'ai.providers.openai.key' => 'test-key']);
        $this->admin = User::factory()->create(['email' => 'boss@example.com']);
    }

    private function makeCall(Team $team, array $attrs = []): Call
    {
        static $n = 0;
        $n++;

        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'idempotency_key' => "mon-{$n}", 'to_number' => '+2348030000'.str_pad((string) $n, 3, '0', STR_PAD_LEFT),
            'status' => 'completed', 'outcome' => 'interested', 'duration_seconds' => 60, 'direction' => 'outbound',
        ]);
    }

    public function test_only_the_platform_admin_can_see_calls_across_workspaces(): void
    {
        [$user, $team] = $this->tenant();
        $this->makeCall($team);

        $this->actingAs($user)->get('/admin/calls')->assertNotFound();
        $this->actingAs($user)->post('/admin/calls/chat', ['question' => 'hi'])->assertNotFound();
        $this->actingAs($user)->put("/admin/calls/workspaces/{$team->id}/pause", ['paused' => true])->assertNotFound();
    }

    public function test_the_admin_sees_every_workspace_and_can_narrow_to_one(): void
    {
        [, $a] = $this->tenant();
        [, $b] = $this->tenant();
        $this->makeCall($a);
        $this->makeCall($a, ['outcome' => 'no_answer']);
        $this->makeCall($b, ['transcript' => 'User: hello there']);

        $this->actingAs($this->admin)->get('/admin/calls')->assertInertia(fn (Assert $p) => $p
            ->component('admin/Calls')->has('calls.data', 3)->where('figures.calls', 3)->where('figures.no_answer', 1));

        $this->actingAs($this->admin)->get("/admin/calls?workspace={$a->id}&outcome=no_answer")->assertInertia(fn (Assert $p) => $p
            ->has('calls.data', 1)->where('calls.data.0.workspace', $a->name));
    }

    public function test_opening_a_call_shows_its_transcript(): void
    {
        [, $team] = $this->tenant();
        $call = $this->makeCall($team, ['transcript' => 'User: I want to stop.', 'summary' => 'Asked to stop.']);

        $this->actingAs($this->admin)->get("/admin/calls?call={$call->id}")->assertInertia(fn (Assert $p) => $p
            ->where('selected.transcript', 'User: I want to stop.')->where('selected.workspace', $team->name));
    }

    public function test_things_that_look_wrong_are_flagged_and_test_calls_are_ignored(): void
    {
        [, $team] = $this->tenant();
        for ($i = 0; $i < 5; $i++) {
            $this->makeCall($team, ['to_number' => '+2348099999999']);
        }
        for ($i = 0; $i < 6; $i++) {
            $this->makeCall($team, ['to_number' => '+2348088888888', 'is_test' => true]);
        }
        $contact = Contact::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Ada', 'phone_e164' => '+2348077777777']);
        $this->makeCall($team, ['contact_id' => $contact->id, 'outcome' => 'opted_out']);
        $this->makeCall($team, ['contact_id' => $contact->id]);

        $kinds = collect(app(CallWatch::class)->flags())->pluck('kind')->all();

        $this->assertContains('repeat', $kinds);
        $this->assertContains('opted_out', $kinds);
        $this->assertNotContains('failing', $kinds);
        $this->assertCount(1, array_filter(app(CallWatch::class)->flags(), fn ($f) => $f['kind'] === 'repeat'), 'the test calls were counted');
    }

    public function test_a_workspace_mostly_failing_is_flagged_and_can_be_paused_and_allowed_again(): void
    {
        [, $team] = $this->tenant();
        for ($i = 0; $i < 10; $i++) {
            $this->makeCall($team, ['status' => 'failed', 'outcome' => 'failed']);
        }
        $this->assertContains('failing', array_column(app(CallWatch::class)->flags(), 'kind'));

        $this->actingAs($this->admin)->put("/admin/calls/workspaces/{$team->id}/pause", ['paused' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) CallingSetting::forTeam($team->id)->kill_switch);

        $this->actingAs($this->admin)->put("/admin/calls/workspaces/{$team->id}/pause", ['paused' => false]);
        $this->assertFalse((bool) CallingSetting::forTeam($team->id)->kill_switch);
    }

    public function test_the_assistant_cites_only_calls_it_looked_at_and_remembers_the_workspace(): void
    {
        [, $team] = $this->tenant();
        $seen = $this->makeCall($team);
        AdminAssistant::fake([
            new ToolCall('t1', 'FindCalls', ['words' => '']),
            "One call is odd [call {$seen->id}]. Also [call 999].",
        ]);

        $this->actingAs($this->admin)->post('/admin/calls/chat', ['question' => 'Anything odd?', 'workspace' => $team->id])->assertSessionHasNoErrors();

        $answer = AdminChatMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame([$seen->id], $answer->citations);
        $this->assertSame($team->id, $answer->team_id);
        $this->assertSame("One call is odd [call {$seen->id}]. Also.", $answer->content);
    }

    public function test_a_chat_about_one_workspace_cannot_read_another(): void
    {
        [, $mine] = $this->tenant();
        [, $other] = $this->tenant();
        $theirs = $this->makeCall($other);
        $lookup = new AdminCallLookup(app(CallWatch::class), $mine->id);

        $this->assertArrayHasKey('error', $lookup->read($theirs->id));
        $this->assertSame(0, $lookup->search(null, null, 30)['calls_found']);
    }

    public function test_what_was_said_in_a_workspace_that_switched_the_assistant_off_stays_hidden(): void
    {
        [, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['analysis_enabled' => false]);
        $call = $this->makeCall($team, ['transcript' => 'User: private words', 'summary' => 'private summary']);

        $read = (new AdminCallLookup(app(CallWatch::class), null))->read($call->id);

        $this->assertStringNotContainsString('private', json_encode($read));
        $this->assertSame($call->id, $read['call']);
    }

    public function test_the_assistant_needs_the_ai_key(): void
    {
        config(['ai.providers.openai.key' => null]);

        $this->actingAs($this->admin)->post('/admin/calls/chat', ['question' => 'Anything odd?'])->assertSessionHasErrors('question');
    }

    public function test_the_assistant_can_pick_out_answered_calls_even_when_none_was_marked_interested(): void
    {
        [, $team] = $this->tenant();
        $this->makeCall($team, ['outcome' => 'no_answer', 'duration_seconds' => 0]);
        $this->makeCall($team, ['outcome' => 'voicemail', 'duration_seconds' => 30]);
        $talked = $this->makeCall($team, ['outcome' => 'not_interested', 'duration_seconds' => 123, 'summary' => 'Declined the offer.']);
        $lookup = new AdminCallLookup(app(CallWatch::class), null);

        $found = $lookup->search(null, null, 7, answeredOnly: true);

        $this->assertSame(1, $found['calls_found']);
        $this->assertSame($talked->id, $found['calls'][0]['call']);
        $this->assertTrue($found['calls'][0]['answered']);
        $this->assertSame(3, $lookup->search(null, null, 7)['calls_found']);
        $this->assertEqualsCanonicalizing(['no_answer' => 1, 'voicemail' => 1, 'not_interested' => 1], $lookup->figures(7)['calls_by_result']);
        $this->assertTrue($lookup->read($talked->id)['answered']);
    }

    public function test_the_chat_history_carries_the_time_of_each_message(): void
    {
        $this->actingAs($this->admin);
        AdminChatMessage::query()->create(['user_id' => $this->admin->id, 'role' => 'user', 'content' => 'Hi']);

        $this->get('/admin/calls')->assertInertia(fn ($page) => $page->where('chat.messages.0.at', fn ($at) => is_string($at) && $at !== ''));
    }
}
