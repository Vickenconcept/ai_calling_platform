<?php

namespace App\Calling\Billing;

use App\Models\Agent;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Collection;

/**
 * What plans are on offer and what a workspace's plan gives it. Until the admin offers a first plan, credit is
 * simply bought as it is needed. After that, extra credit is for workspaces on a plan.
 */
class Plans
{
    /** @return Collection<int, Plan> */
    public function onOffer(): Collection
    {
        return Plan::query()->where('is_active', true)->orderBy('price_cents')->orderBy('id')->get();
    }

    public function inUse(): bool
    {
        return Plan::query()->where('is_active', true)->exists();
    }

    public function current(int $teamId): ?Subscription
    {
        return Subscription::withoutGlobalScopes()->current()->with('plan')->where('team_id', $teamId)->first();
    }

    public function pricePerMinute(int $teamId): int
    {
        return (int) ($this->current($teamId)?->plan->price_cents_per_minute ?? config('calling.billing.price_cents_per_minute'));
    }

    /** Whether a plan has to be chosen before credit can be bought. */
    public function needsPlan(int $teamId): bool
    {
        return $this->inUse() && ! $this->current($teamId) && ! app(Credits::class)->isPlatformTeam($teamId);
    }

    /** What to tell someone who has nothing left to call with. */
    public function howToGoOn(int $teamId): string
    {
        return $this->needsPlan($teamId) ? 'Choose a plan' : 'Add credit';
    }

    /** Why this workspace may not add another agent, or null when it may. */
    public function agentRefusal(int $teamId): ?string
    {
        $plan = $this->current($teamId)?->plan;
        if (! $plan?->max_agents || Agent::withoutGlobalScopes()->where('team_id', $teamId)->count() < $plan->max_agents) {
            return null;
        }

        return "Your {$plan->name} plan comes with {$plan->max_agents} ".($plan->max_agents === 1 ? 'agent' : 'agents').'. Move to a bigger plan in Billing to add more.';
    }

    /** @return array<string, mixed> What a customer or visitor is shown about a plan. */
    public function present(Plan $plan): array
    {
        $perMinute = (int) ($plan->price_cents_per_minute ?? config('calling.billing.price_cents_per_minute'));

        return [
            ...$plan->only(['id', 'name', 'description', 'price_cents', 'credit_cents', 'rollover', 'highlighted']),
            'per_minute_cents' => $perMinute,
            'minutes' => $perMinute > 0 ? intdiv($plan->credit_cents, $perMinute) : null,
            'offers' => [
                $plan->max_agents ? $plan->max_agents.($plan->max_agents === 1 ? ' AI agent' : ' AI agents') : 'As many AI agents as you like',
                ...($plan->max_concurrent ? [$plan->max_concurrent.($plan->max_concurrent === 1 ? ' call at a time' : ' calls at once')] : []),
                ...($plan->daily_call_limit ? ['Up to '.number_format($plan->daily_call_limit).' calls a day in each campaign'] : []),
                ...($plan->own_number ? ['Can have a phone number of your own'] : []),
                ...($plan->rollover ? ['Unused credit is kept'] : []),
                ...($plan->features ?? []),
            ],
        ];
    }
}
