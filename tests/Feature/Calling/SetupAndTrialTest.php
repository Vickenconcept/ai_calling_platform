<?php

namespace Tests\Feature\Calling;

use App\Calling\Agents\AgentLibrary;
use App\Calling\Agents\JobDesigner;
use App\Calling\Billing\Credits;
use App\Calling\Billing\RecordCallUsage;
use App\Calling\Billing\Trial;
use App\Calling\Calls\TestCallService;
use App\Calling\Exceptions\TestCallRefused;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\UsageEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SetupAndTrialTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'fake',
            'calling.default_telephony_provider' => 'fake',
            'calling.billing.allow_negative_balance' => false,
            'calling.trial.days' => 7,
            'calling.trial.minutes' => 10,
            'app.admin_email' => 'boss@example.com',
        ]);
        Queue::fake();
    }

    private function register(): User
    {
        $this->post(route('register.store'), [
            'name' => 'Ngozi Eze', 'email' => 'ngozi@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ]);
        $user = User::where('email', 'ngozi@example.com')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** @return array<string, mixed> */
    private function answers(array $over = []): array
    {
        return $over + [
            'industry' => 'healthcare', 'business_name' => 'St. Mary Clinic', 'country' => 'NG', 'goal' => 'appointment_setter',
            'agent_name' => 'Ada', 'test_number' => '+2348022222222', 'confirm_test_number' => true,
        ];
    }

    public function test_a_new_account_gets_the_wizard_and_a_first_agent_for_its_line_of_work(): void
    {
        $user = $this->register();
        $slug = $user->currentTeam->slug;

        $this->actingAs($user)->get("/{$slug}/dashboard")->assertRedirect(route('onboarding.show', ['current_team' => $slug]));
        $this->actingAs($user)->get("/{$slug}/onboarding")->assertOk();
        $this->actingAs($user)->post("/{$slug}/onboarding", $this->answers())->assertRedirect(route('dashboard', ['current_team' => $slug]));

        $agent = Agent::withoutGlobalScopes()->sole();
        $this->assertSame(['Ada', 'St. Mary Clinic', 'appointment_setter', 'published'], [$agent->name, $agent->business_name, $agent->use_case, $agent->status]);
        $this->assertStringContainsString('triage', implode(' ', $agent->knowledge));
        $this->assertStringContainsString('no diagnosis', $agent->restrictions);
        $this->assertSame('+2348022222222', CallingSetting::forTeam($user->current_team_id)->test_number);
        $this->actingAs($user->fresh())->get("/{$slug}/dashboard")->assertOk();
    }

    public function test_work_that_is_not_listed_still_gets_an_agent(): void
    {
        $user = $this->register();
        $slug = $user->currentTeam->slug;

        $this->actingAs($user)->post("/{$slug}/onboarding", $this->answers(['industry' => 'other']))->assertSessionHasErrors('occupation');
        $this->actingAs($user)->post("/{$slug}/onboarding", $this->answers(['industry' => 'other', 'occupation' => 'Fish farming']))->assertSessionHasNoErrors();

        $this->assertStringContainsString('Fish farming', implode(' ', Agent::withoutGlobalScopes()->sole()->knowledge));
    }

    public function test_every_line_of_work_names_real_calling_jobs(): void
    {
        $library = app(AgentLibrary::class);

        foreach (config('industries') as $key => $industry) {
            $this->assertSame([], array_diff($industry['goals'], array_keys(config('agent_templates'))), $key);
            $this->assertLessThanOrEqual(1000, strlen($industry['rules']), $key);
            $this->assertNotSame([], $library->templates($key), $key);
        }
        $this->assertStringContainsString('a viewing', $library->templates('real_estate')['appointment_setter']['objective']);
    }

    public function test_each_line_of_work_has_its_own_wording_for_every_job_it_offers(): void
    {
        foreach (config('industries') as $key => $industry) {
            $this->assertSame([], array_diff($industry['goals'], array_keys((array) config("industry_jobs.{$key}"))), $key);
        }
        $library = app(AgentLibrary::class);
        $this->assertSame('School fees reminder', $library->templates('school')['payment_reminder']['label']);
        $this->assertStringContainsString('never ask for card', $library->templates('school')['payment_reminder']['objective']);
        $this->assertSame('Refill reminders', $library->templates('pharmacy')['reminder']['label']);
    }

    public function test_jobs_are_designed_for_work_that_is_not_listed(): void
    {
        config(['ai.providers.openai.key' => 'test-key']);
        $job = ['kind' => 'lead_qualifier', 'label' => 'Fish buyer calls', 'tagline' => 'Finds bulk buyers', 'objective' => 'Find who wants catfish.',
            'opening_line' => 'Hello, {{agent_name}} from {{business_name}} about catfish.', 'questions' => ['How many kilos?']];
        JobDesigner::fake(fn () => ['jobs' => [$job, ['kind' => 'survey', 'label' => 'No greeting', 'objective' => 'x', 'opening_line' => 'Hi']]]);
        $user = $this->register();
        $slug = $user->currentTeam->slug;

        $this->actingAs($user)->get("/{$slug}/onboarding?occupation=Fish+farming", [
            'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'onboarding/Index', 'X-Inertia-Partial-Data' => 'designed',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->assertJsonPath('props.designed.goals', ['lead_qualifier']);

        $this->actingAs($user)->post("/{$slug}/onboarding", $this->answers(['industry' => 'other', 'occupation' => 'Fish farming', 'goal' => 'lead_qualifier']))->assertSessionHasNoErrors();
        $this->assertSame('Find who wants catfish.', Agent::withoutGlobalScopes()->sole()->objective);
        $this->assertArrayHasKey('jobs', $user->currentTeam->refresh()->setup_profile);
    }

    public function test_changing_the_free_days_moves_running_trials_but_not_finished_ones(): void
    {
        $this->travelTo('2026-12-17 09:00:00');
        $running = $this->register()->currentTeam;
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $finished = $admin->currentTeam;
        $finished->forceFill(['trial_ends_at' => now()->subDay()])->save();

        $this->actingAs($admin)->put(route('admin.settings'), [
            'price_cents_per_minute' => 15, 'number_monthly_cents' => 500, 'number_markup_percent' => 0, 'calls_paused' => false, 'trial_days' => 2,
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-19', $running->refresh()->trial_ends_at->toDateString());
        $this->assertSame('2026-12-16', $finished->refresh()->trial_ends_at->toDateString());
    }

    public function test_trial_calls_are_free_until_the_minutes_or_days_run_out(): void
    {
        $team = $this->register()->currentTeam;
        $credits = app(Credits::class);
        $this->assertTrue($credits->hasCredit($team->id));

        $agent = $this->agent($team);
        $call = Call::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'agent_id' => $agent->id, 'idempotency_key' => 't1', 'telephony_provider' => 'fake',
            'from_number' => '+2348000000001', 'to_number' => '+2348022222222', 'status' => 'completed', 'duration_seconds' => 600,
        ]);
        app(RecordCallUsage::class)->handle(['call_id' => $call->id], $team->id);

        $this->assertSame([Trial::USAGE, 0], [UsageEntry::withoutGlobalScopes()->sole()->type, $credits->balanceCents($team->id)]);
        $this->assertFalse($credits->hasCredit($team->id));

        config(['calling.trial.minutes' => 0]);
        $this->assertTrue($credits->hasCredit($team->id));
        $this->travel(8)->days();
        $this->assertFalse($credits->hasCredit($team->id));
    }

    public function test_an_ended_trial_stops_test_calls_until_the_admin_adds_days(): void
    {
        $user = $this->register();
        $team = $user->currentTeam;
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $agent = $this->agent($team);
        $this->number($team);
        CallingSetting::forTeam($team->id)->forceFill(['test_number' => '+2348022222222', 'test_number_confirmed_at' => now()])->save();
        $this->travel(8)->days();

        $start = fn () => app(TestCallService::class)->start($team->id, $agent);
        $this->assertThrows($start, TestCallRefused::class, 'trial has ended');
        $this->actingAs($user)->post("/admin/workspaces/{$team->id}/trial", ['days' => 3])->assertNotFound();
        $this->actingAs($admin)->post("/admin/workspaces/{$team->id}/trial", ['days' => 3])->assertSessionHas('success');

        $this->assertSame(3, app(Trial::class)->status($team->id)['days_left']);
        $this->assertNotNull($start()->id);
    }
}
