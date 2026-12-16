<?php

namespace Tests\Feature\Calling;

use App\Calling\Insights\CallAnalyst;
use App\Calling\Outbox\Outbox;
use App\Calling\Outbox\OutboxDispatcher;
use App\Jobs\AnalyseCallJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CallInsight;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CallAnalysisTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['ai.providers.openai.key' => 'test-key', 'calling.analysis.monthly_limit' => 5]);
    }

    private function finishedCall(Team $team, array $attrs = []): Call
    {
        static $n = 0;
        $n++;

        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'idempotency_key' => "analysis-{$n}", 'to_number' => '+2348022222222', 'status' => 'completed',
            'transcript' => "Agent: How can I help?\nUser: Your receptionist was very rude to me yesterday.",
        ]);
    }

    private function fakeAnalyst(array $items): void
    {
        CallAnalyst::fake(fn () => ['mood' => 'unhappy', 'urgent' => false, 'items' => $items]);
    }

    private function item(string $quote): array
    {
        return ['kind' => 'complaint', 'topic' => 'Front desk', 'detail' => 'The receptionist was rude.', 'quote' => $quote, 'severity' => 'medium'];
    }

    public function test_a_finished_call_is_read_and_only_words_the_caller_said_are_kept(): void
    {
        [, $team] = $this->tenant();
        $call = $this->finishedCall($team);
        $this->fakeAnalyst([$this->item('receptionist was very rude'), $this->item('I will never come back'), $this->item('How can I help?')]);

        Outbox::publish('call.completed', ['call_id' => $call->id], $team->id);
        app(OutboxDispatcher::class)->dispatchPending();

        $insight = CallInsight::withoutGlobalScopes()->sole();
        $this->assertSame([$team->id, $call->id, 'front desk', 'receptionist was very rude'], [$insight->team_id, $insight->call_id, $insight->topic, $insight->quote]);
        $this->assertSame('unhappy', $call->refresh()->mood);
        $this->assertNotNull($call->analysed_at);

        AnalyseCallJob::dispatchSync($call->id);
        $this->assertSame(1, CallInsight::withoutGlobalScopes()->count());
    }

    public function test_nothing_is_sent_when_it_may_not_be_read(): void
    {
        [, $team] = $this->tenant();
        CallAnalyst::fake()->preventStrayPrompts();
        $read = fn (Call $call) => AnalyseCallJob::dispatchSync($call->id);

        $read($this->finishedCall($team, ['transcript' => 'Agent: Hello?']));

        config(['calling.analysis.monthly_limit' => 0]);
        $read($this->finishedCall($team));

        config(['calling.analysis.monthly_limit' => 5]);
        CallingSetting::forTeam($team->id)->update(['analysis_enabled' => false]);
        $read($this->finishedCall($team));

        CallingSetting::forTeam($team->id)->update(['analysis_enabled' => true]);
        config(['ai.providers.openai.key' => null]);
        $read($this->finishedCall($team));

        CallAnalyst::assertNeverPrompted();
        $this->assertSame(0, Call::withoutGlobalScopes()->whereNotNull('analysed_at')->count());
    }

    public function test_the_call_page_shows_findings_to_its_own_workspace_only(): void
    {
        [$user, $team] = $this->tenant();
        [$other] = $this->tenant();
        $call = $this->finishedCall($team);
        CallInsight::factory()->create(['team_id' => $team->id, 'call_id' => $call->id]);

        $this->actingAs($user)->get("/{$team->slug}/calling/calls/{$call->id}")
            ->assertInertia(fn ($page) => $page->has('call.insights', 1));
        $this->actingAs($other)->get("/{$other->currentTeam->slug}/calling/calls/{$call->id}")->assertNotFound();
    }
}
