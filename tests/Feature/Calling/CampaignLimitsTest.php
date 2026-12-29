<?php

namespace Tests\Feature\Calling;

use App\Calling\Campaigns\CampaignLimits;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CampaignLimitsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['app.admin_email' => 'boss@example.com']);
    }

    private function admin(): User
    {
        return User::factory()->create(['email' => 'boss@example.com']);
    }

    private function newCampaign(User $user, $team, array $extra = []): Campaign
    {
        $agent = $this->agent($team);
        $this->actingAs($user)->post("/{$team->slug}/calling/campaigns", $extra + [
            'name' => 'Follow up', 'agent_id' => $agent->id, 'timezone' => 'Africa/Lagos',
            'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00', 'calling_days' => [1, 2, 3],
        ])->assertSessionHasNoErrors();

        return Campaign::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();
    }

    public function test_a_new_campaign_takes_the_platform_limits_and_ignores_what_the_customer_sends(): void
    {
        config(['calling.defaults.max_concurrent' => 3, 'calling.defaults.calls_per_minute' => 6, 'calling.defaults.daily_call_limit' => 40, 'calling.defaults.max_attempts' => 3, 'calling.defaults.retry_interval_minutes' => 120]);
        [$user, $team] = $this->tenant();

        $campaign = $this->newCampaign($user, $team, ['max_concurrent' => 50, 'calls_per_minute' => 120, 'daily_call_limit' => 9999, 'max_attempts' => 10, 'retry_interval_minutes' => 5]);

        $this->assertSame([3, 6, 40, 3, 120], [$campaign->max_concurrent, $campaign->calls_per_minute, $campaign->daily_call_limit, $campaign->max_attempts, $campaign->retry_interval_minutes]);
    }

    public function test_an_account_the_admin_gave_its_own_limits_uses_them(): void
    {
        config(['calling.defaults.max_concurrent' => 2, 'calling.limits.tenant_max_concurrent' => 5]);
        [$user, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['max_concurrent' => 4, 'daily_call_limit' => 250]);

        $campaign = $this->newCampaign($user, $team);

        $this->assertSame(4, $campaign->max_concurrent);
        $this->assertSame(250, $campaign->daily_call_limit);
        $this->assertSame((int) config('calling.defaults.calls_per_minute'), $campaign->calls_per_minute);
    }

    public function test_limits_never_go_above_the_hard_ceiling(): void
    {
        config(['calling.limits.tenant_max_concurrent' => 5, 'calling.limits.tenant_calls_per_minute' => 20]);
        [, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['max_concurrent' => 40, 'calls_per_minute' => 100]);

        $limits = app(CampaignLimits::class)->forTeam($team->id);

        $this->assertSame(5, $limits['max_concurrent']);
        $this->assertSame(20, $limits['calls_per_minute']);
    }

    public function test_saving_platform_limits_updates_campaigns_that_are_not_finished(): void
    {
        [, $team] = $this->tenant();
        $agent = $this->agent($team);
        $number = $this->number($team);
        $running = $this->campaign($team, $agent, $number, ['status' => 'running', 'max_concurrent' => 1]);
        $done = $this->campaign($team, $agent, $number, ['status' => 'completed', 'max_concurrent' => 1]);

        $this->actingAs($this->admin())->put('/admin/settings', [
            'price_cents_per_minute' => 15, 'number_monthly_cents' => 500, 'number_markup_percent' => 20, 'calls_paused' => false,
            'campaign_max_concurrent' => 4, 'campaign_calls_per_minute' => 12, 'campaign_daily_call_limit' => 80, 'campaign_max_attempts' => 3, 'campaign_retry_interval_minutes' => 60,
        ])->assertSessionHasNoErrors();

        $this->assertSame(4, $running->refresh()->max_concurrent);
        $this->assertSame(3, $running->max_attempts);
        $this->assertSame(1, $done->refresh()->max_concurrent);
        $this->assertSame(4, config('calling.defaults.max_concurrent'));
    }

    public function test_the_admin_cannot_save_platform_limits_above_the_hard_ceiling(): void
    {
        config(['calling.limits.tenant_max_concurrent' => 5]);

        $this->actingAs($this->admin())->put('/admin/settings', [
            'price_cents_per_minute' => 15, 'number_monthly_cents' => 500, 'number_markup_percent' => 20, 'calls_paused' => false,
            'campaign_max_concurrent' => 6,
        ])->assertSessionHasErrors('campaign_max_concurrent');
    }

    public function test_the_admin_can_set_and_clear_one_accounts_limits_and_its_campaigns_follow(): void
    {
        config(['calling.limits.tenant_max_concurrent' => 5]);
        [$owner, $team] = $this->tenant();
        $campaign = $this->newCampaign($owner, $team);
        $admin = $this->admin();

        $this->actingAs($admin)->put("/admin/workspaces/{$team->id}/limits", ['max_concurrent' => 3, 'daily_call_limit' => 500, 'calls_per_minute' => null, 'max_attempts' => null, 'retry_interval_minutes' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $campaign->refresh()->max_concurrent);
        $this->assertSame(500, $campaign->daily_call_limit);

        $this->actingAs($admin)->put("/admin/workspaces/{$team->id}/limits", ['max_concurrent' => null])->assertSessionHasNoErrors();
        $this->assertNull(CallingSetting::forTeam($team->id)->max_concurrent);
        $this->assertSame((int) config('calling.defaults.max_concurrent'), $campaign->refresh()->max_concurrent);
    }

    public function test_one_accounts_limits_stay_inside_the_ceiling_and_only_the_admin_may_set_them(): void
    {
        config(['calling.limits.tenant_max_concurrent' => 5]);
        [$owner, $team] = $this->tenant();

        $this->actingAs($this->admin())->put("/admin/workspaces/{$team->id}/limits", ['max_concurrent' => 6])->assertSessionHasErrors('max_concurrent');
        $this->actingAs($owner)->put("/admin/workspaces/{$team->id}/limits", ['max_concurrent' => 2])->assertNotFound();
        $this->assertNull(CallingSetting::forTeam($team->id)->max_concurrent);
    }
}
