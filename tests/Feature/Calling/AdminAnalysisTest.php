<?php

namespace Tests\Feature\Calling;

use App\Calling\Admin\CallAnalysis;
use App\Models\Call;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AdminAnalysisTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['app.admin_email' => 'boss@example.com']);
    }

    /** @param array<string, mixed> $attrs */
    private function logCall(int $teamId, array $attrs = []): Call
    {
        static $n = 0;

        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $teamId, 'idempotency_key' => 'a'.++$n, 'direction' => 'outbound', 'status' => 'completed', 'outcome' => 'interested',
            'duration_seconds' => 60, 'from_number' => '+12012579376', 'to_number' => '+2348011111111', 'voice_provider' => 'elevenlabs',
            'telephony_provider' => 'signalwire', 'provider_cost_cents' => 25,
        ]);
    }

    public function test_the_report_counts_answers_minutes_cost_countries_and_services(): void
    {
        [, $team] = $this->tenant();
        $this->logCall($team->id);
        $this->logCall($team->id, ['to_number' => '+233201234567', 'duration_seconds' => 120, 'provider_cost_cents' => 50]);
        $this->logCall($team->id, ['outcome' => 'no_answer', 'duration_seconds' => 0, 'provider_cost_cents' => 0, 'voice_provider' => 'retell', 'telephony_provider' => 'africastalking']);
        $this->logCall($team->id, ['is_test' => true]);

        $report = app(CallAnalysis::class)->report(null, 30);

        $this->assertSame(3, $report['tiles']['calls']);
        $this->assertSame(2, $report['tiles']['answered']);
        $this->assertSame(67, $report['tiles']['answer_rate']);
        $this->assertSame(3, $report['tiles']['minutes']);
        $this->assertSame(90, $report['tiles']['average_seconds']);
        $this->assertSame(75, $report['tiles']['cost_cents']);
        $this->assertSame(30, count($report['daily']['days']));
        $this->assertSame(3, array_sum($report['daily']['calls']));
        $this->assertSame(['interested' => 2, 'no_answer' => 1], $report['results']);
        $this->assertEqualsCanonicalizing(['Nigeria', 'Ghana'], array_column($report['countries'], 'country'));
        $this->assertEqualsCanonicalizing(['elevenlabs', 'retell'], array_column($report['services'], 'voice'));
        $this->assertSame(4, app(CallAnalysis::class)->report(null, 30, true)['tiles']['calls']);
    }

    public function test_one_workspace_can_be_looked_at_alone_and_old_calls_are_left_out(): void
    {
        [, $first] = $this->tenant();
        [, $second] = $this->tenant();
        $this->logCall($first->id);
        $this->logCall($second->id);
        $this->logCall($second->id)->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->assertSame(1, app(CallAnalysis::class)->report($first->id, 30)['tiles']['calls']);
        $this->assertSame(1, app(CallAnalysis::class)->report($second->id, 30)['tiles']['calls']);
        $this->assertSame(2, app(CallAnalysis::class)->report($second->id, 90)['tiles']['calls']);
    }

    public function test_only_the_platform_admin_can_open_the_page(): void
    {
        [$owner] = $this->tenant();
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($owner)->get('/admin/analysis')->assertNotFound();
        $this->actingAs($admin)->get('/admin/analysis?days=7')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/Analysis')->where('filters.days', 7)->has('report.tiles'));
        $this->actingAs($admin)->get('/admin/analysis?days=5')->assertSessionHasErrors('days');
    }
}
