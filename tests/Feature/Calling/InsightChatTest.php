<?php

namespace Tests\Feature\Calling;

use App\Calling\Insights\CallLookup;
use App\Calling\Insights\InsightAssistant;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\InsightMessage;
use App\Models\SystemFailure;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class InsightChatTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['ai.providers.openai.key' => 'test-key', 'calling.analysis.monthly_limit' => 100, 'calling.analysis.chat_monthly_limit' => 5]);
        [$this->user, $this->team] = $this->tenant();
    }

    private function finishedCall(Team $team): Call
    {
        static $n = 0;
        $n++;

        return Call::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'idempotency_key' => "chat-{$n}", 'to_number' => '+2348022222222', 'status' => 'completed',
            'transcript' => 'User: I waited too long.',
        ]);
    }

    private function ask(string $question = 'What are people unhappy about?')
    {
        return $this->actingAs($this->user)->post("/{$this->team->slug}/calling/insights/chat", ['question' => $question]);
    }

    public function test_an_answer_cites_only_calls_it_looked_up_in_the_workspace(): void
    {
        $mine = $this->finishedCall($this->team);
        $theirs = $this->finishedCall($this->tenant()[1]);
        InsightAssistant::fake([
            new ToolCall('t1', 'SearchCalls', ['words' => 'waited']),
            "People waited too long [calls {$mine->id}, {$theirs->id}]. Also [call 999].",
        ]);

        $this->ask()->assertSessionHasNoErrors();

        $answer = InsightMessage::withoutGlobalScopes()->where('role', 'assistant')->sole();
        $this->assertSame([$mine->id], $answer->citations);
        $this->assertSame("People waited too long [call {$mine->id}]. Also.", $answer->content);
    }

    public function test_another_workspaces_calls_cannot_be_looked_up(): void
    {
        $theirs = $this->finishedCall($this->tenant()[1]);
        $lookup = new CallLookup($this->team->id, false);

        $this->assertArrayHasKey('error', $lookup->read($theirs->id));
        $this->assertSame(['calls_found' => 0, 'calls' => []], $lookup->search('waited', null, 30));
        $this->assertFalse($lookup->saw($theirs->id));
    }

    public function test_questions_stop_at_the_monthly_limit_and_when_switched_off(): void
    {
        InsightAssistant::fake(fn () => 'Nothing yet.');
        config(['calling.analysis.chat_monthly_limit' => 1]);

        $this->ask()->assertSessionHasNoErrors();
        $this->actingAs($this->user)->delete("/{$this->team->slug}/calling/insights/chat");
        $this->ask()->assertSessionHasErrors('question');

        config(['calling.analysis.chat_monthly_limit' => 5]);
        CallingSetting::forTeam($this->team->id)->update(['analysis_enabled' => false]);
        $this->ask()->assertSessionHasErrors('question');
        $this->assertSame(2, InsightMessage::withoutGlobalScopes()->count());
    }

    public function test_a_passing_hiccup_is_tried_again_and_a_real_failure_is_recorded_for_the_admin(): void
    {
        $tries = 0;
        InsightAssistant::fake(function () use (&$tries) {
            if (++$tries === 1) {
                throw RateLimitedException::forProvider('openai');
            }

            return 'Here you go.';
        });

        $this->ask()->assertSessionHasNoErrors();
        $this->assertSame(2, $tries);

        InsightAssistant::fake(fn () => throw new \RuntimeException('tool blew up'));

        $this->ask()->assertSessionHasErrors(['question' => 'No answer just now. Try again in a minute, or ask it a little more simply.']);
        $this->assertSame(1, SystemFailure::query()->where('part', 'Ask your calls')->count());
    }
}
