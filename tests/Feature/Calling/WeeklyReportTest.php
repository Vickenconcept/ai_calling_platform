<?php

namespace Tests\Feature\Calling;

use App\Calling\Insights\CallAnalyst;
use App\Calling\Insights\IssueAdvisor;
use App\Jobs\AnalyseCallJob;
use App\Jobs\SendWeeklyReportsJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CallInsight;
use App\Models\CallIssue;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Notifications\UrgentCall;
use App\Notifications\WeeklyReportReady;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WeeklyReportTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['ai.providers.openai.key' => 'test-key', 'calling.analysis.monthly_limit' => 100]);
        Notification::fake();
        $this->travelTo('2026-12-21 09:00:00'); // a Monday
        [$this->user, $this->team] = $this->tenant();
        CallingSetting::forTeam($this->team->id)->update(['country' => 'NG']);
    }

    private function finishedCall(array $attrs = []): Call
    {
        static $n = 0;
        $n++;

        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $this->team->id, 'idempotency_key' => "wr-{$n}", 'to_number' => '+2348022222222', 'status' => 'completed',
            'outcome' => 'interested', 'transcript' => 'User: Do you accept my insurance?',
        ]);
    }

    private function point(Call $call): void
    {
        CallInsight::factory()->create(['team_id' => $this->team->id, 'call_id' => $call->id, 'kind' => 'unanswered', 'topic' => 'insurance']);
    }

    public function test_the_report_goes_to_the_owner_once_on_monday_morning(): void
    {
        IssueAdvisor::fake(fn () => ['actions' => ['Tell your agent which insurers you accept.']]);
        foreach (range(1, 3) as $i) {
            $this->point($this->finishedCall(['analysed_at' => now()]));
        }

        SendWeeklyReportsJob::dispatchSync();
        SendWeeklyReportsJob::dispatchSync();

        $report = WeeklyReport::withoutGlobalScopes()->sole();
        $this->assertSame(3, $report->data['week']['calls']);
        $this->assertSame(['Tell your agent which insurers you accept.'], $report->data['advice']['actions']);
        Notification::assertSentToTimes($this->user, WeeklyReportReady::class, 1);
        $this->assertStringContainsString('Insurance (unanswered question): 3 this week', implode(' ', (new WeeklyReportReady($report))->toMail($this->user)->introLines));
    }

    public function test_no_report_before_the_hour_or_when_switched_off(): void
    {
        $this->point($this->finishedCall(['analysed_at' => now()]));

        $this->travelTo('2026-12-21 05:00:00'); // 6 am in Lagos
        SendWeeklyReportsJob::dispatchSync();

        $this->travelTo('2026-12-21 09:00:00');
        CallingSetting::forTeam($this->team->id)->update(['weekly_report_enabled' => false]);
        SendWeeklyReportsJob::dispatchSync();

        $this->assertSame(0, WeeklyReport::withoutGlobalScopes()->count());
        Notification::assertNothingSent();
    }

    public function test_an_urgent_real_call_alerts_the_owner(): void
    {
        CallAnalyst::fake(fn () => ['mood' => 'unhappy', 'urgent' => true, 'items' => []]);

        AnalyseCallJob::dispatchSync($this->finishedCall(['is_test' => true])->id);
        Notification::assertNothingSent();

        AnalyseCallJob::dispatchSync($this->finishedCall()->id);
        Notification::assertSentToTimes($this->user, UrgentCall::class, 1);
    }

    public function test_the_owners_answer_is_added_to_the_agent(): void
    {
        $agent = $this->agent($this->team, ['knowledge' => ['Open weekdays.']]);
        $this->point($this->finishedCall());
        $lesson = ['kind' => 'unanswered', 'topic' => 'insurance', 'agent_id' => $agent->id, 'answer' => 'Yes, we accept Hygeia.'];

        $this->actingAs($this->user)->post("/{$this->team->slug}/calling/insights/teach", $lesson)->assertSessionHas('success');

        $this->assertSame(['Open weekdays.', 'About insurance: Yes, we accept Hygeia.'], $agent->refresh()->knowledge);
        $this->assertSame(2, $agent->version);
        $this->assertSame('fixed', CallIssue::withoutGlobalScopes()->sole()->status);

        [$other, $theirs] = $this->tenant();
        $this->actingAs($other)->post("/{$theirs->slug}/calling/insights/teach", $lesson)->assertNotFound();
    }
}
