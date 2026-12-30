<?php

namespace App\Calling\Campaigns;

use App\Calling\Billing\Plans;
use App\Models\CallingSetting;
use App\Models\Campaign;

/**
 * How fast campaigns may call and how often they retry. Customers do not choose these: the admin sets
 * them once for every account and can override them for one account. A saved change reaches the
 * campaigns that have not finished, so the limit can be tuned at any time.
 */
class CampaignLimits
{
    /** The settings an account can be given its own value for. */
    public const FIELDS = ['max_concurrent', 'calls_per_minute', 'daily_call_limit', 'max_attempts', 'retry_interval_minutes'];

    /**
     * The account's own value if the admin gave it one, then what its plan gives, otherwise the platform value. Calls at once and
     * calls per minute never go above the hard ceiling in config, whatever is saved.
     *
     * @return array{max_concurrent: int, calls_per_minute: int, daily_call_limit: int, max_attempts: int, retry_interval_minutes: int}
     */
    public function forTeam(int $teamId): array
    {
        $own = CallingSetting::forTeam($teamId);
        $plan = app(Plans::class)->current($teamId)?->plan;
        $limits = [];
        foreach (self::FIELDS as $field) {
            $limits[$field] = max(1, (int) ($own->{$field} ?: $plan?->{$field} ?: config("calling.defaults.{$field}")));
        }

        $limits['max_concurrent'] = min($limits['max_concurrent'], $this->hardCeiling('max_concurrent'));
        $limits['calls_per_minute'] = min($limits['calls_per_minute'], $this->hardCeiling('calls_per_minute'));

        return $limits;
    }

    public function hardCeiling(string $field): int
    {
        return max(1, (int) config($field === 'max_concurrent' ? 'calling.limits.tenant_max_concurrent' : 'calling.limits.tenant_calls_per_minute'));
    }

    /** Give every campaign of this account that is not finished the account's current limits. */
    public function applyToCampaigns(int $teamId): void
    {
        Campaign::withoutGlobalScopes()->where('team_id', $teamId)->whereNotIn('status', ['completed'])->update($this->forTeam($teamId));
    }

    /** After a platform-wide change: every account with campaigns follows it. */
    public function applyToAllCampaigns(): void
    {
        Campaign::withoutGlobalScopes()->distinct()->pluck('team_id')->each(fn (int $teamId) => $this->applyToCampaigns($teamId));
    }
}
