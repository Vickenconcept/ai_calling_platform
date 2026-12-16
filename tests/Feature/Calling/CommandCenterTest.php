<?php

namespace Tests\Feature\Calling;

use App\Calling\Insights\IssueAdvisor;
use App\Models\Call;
use App\Models\CallInsight;
use App\Models\CallIssue;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CommandCenterTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['ai.providers.openai.key' => 'test-key', 'calling.analysis.monthly_limit' => 100]);
        $this->travelTo('2026-12-16 12:00:00');
        [$this->user, $this->team] = $this->tenant();
    }

    private function complaint(int $daysAgo, array $call = [], ?Team $team = null): Call
    {
        static $n = 0;
        $n++;
        $team ??= $this->team;
        $at = now()->subDays($daysAgo);
        $row = Call::withoutGlobalScopes()->create($call + [
            'team_id' => $team->id, 'idempotency_key' => "cc-{$n}", 'to_number' => '+2348022222222', 'status' => 'completed',
            'outcome' => 'interested', 'mood' => 'unhappy',
        ]);
        $row->forceFill(['created_at' => $at])->save();
        CallInsight::factory()->create(['team_id' => $team->id, 'call_id' => $row->id, 'topic' => 'waiting time', 'occurred_at' => $at]);

        return $row;
    }

    private function url(string $path = ''): string
    {
        return "/{$this->team->slug}/calling/insights{$path}";
    }

    public function test_it_compares_the_weeks_and_leaves_out_test_calls_and_other_workspaces(): void
    {
        $this->complaint(1);
        $this->complaint(2);
        $this->complaint(9);
        $this->complaint(1, ['is_test' => true]);
        $this->complaint(1, team: $this->tenant()[1]);

        $this->actingAs($this->user)->get($this->url())->assertInertia(fn ($page) => $page
            ->component('calling/CommandCenter')
            ->where('report.week.complaints', 2)
            ->where('report.before.complaints', 1)
            ->where('report.issues.0.week', 2)
            ->where('report.issues.0.needs_attention', true));

        $this->actingAs($this->user)->get($this->url('?tests=1'))
            ->assertInertia(fn ($page) => $page->where('report.week.complaints', 3));
    }

    public function test_a_fixed_issue_is_checked_again(): void
    {
        $this->complaint(2);
        $point = ['kind' => 'complaint', 'topic' => 'waiting time'];
        $this->actingAs($this->user)->put($this->url('/issues'), $point + ['status' => 'fixed'])->assertRedirect();

        $this->get($this->url())->assertInertia(fn ($page) => $page
            ->where('report.issues.0.since_marked', 0)
            ->where('report.issues.0.needs_attention', false));

        $this->travel(2)->days();
        $this->complaint(0);
        $this->get($this->url())->assertInertia(fn ($page) => $page
            ->where('report.issues.0.since_marked', 1)
            ->where('report.issues.0.needs_attention', true));
    }

    public function test_advice_is_given_only_for_the_workspaces_own_issues(): void
    {
        IssueAdvisor::fake(fn () => ['actions' => ['Add a second person at the front desk on busy days.']]);
        $this->complaint(1);
        $point = ['kind' => 'complaint', 'topic' => 'waiting time'];

        $this->actingAs($this->user)->post($this->url('/advice'), $point)->assertRedirect();
        $this->assertSame(['Add a second person at the front desk on busy days.'], CallIssue::withoutGlobalScopes()->sole()->advice);

        [$other, $theirs] = $this->tenant();
        $this->actingAs($other)->post("/{$theirs->slug}/calling/insights/advice", $point)->assertNotFound();
        $this->actingAs($other)->put("/{$theirs->slug}/calling/insights/issues", $point + ['status' => 'fixed'])->assertNotFound();
    }
}
