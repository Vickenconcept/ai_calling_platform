<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Billing\Plans;
use App\Calling\Billing\Subscriptions;
use App\Calling\Campaigns\CampaignLimits;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The monthly plans customers choose from. */
class PlanController extends Controller
{
    public function index(CampaignLimits $limits): Response
    {
        $running = fn ($query) => $query->withoutGlobalScopes()->current();
        $paying = Subscription::withoutGlobalScopes()->current()->whereNull('cancelled_at');

        return Inertia::render('admin/Plans', [
            'plans' => Plan::query()->withCount(['subscriptions' => $running])->orderBy('price_cents')->orderBy('id')->get(),
            'totals' => ['customers' => Subscription::withoutGlobalScopes()->current()->count(), 'monthly_cents' => (int) $paying->sum('price_cents')],
            'pricePerMinuteCents' => (int) config('calling.billing.price_cents_per_minute'),
            'ceiling' => $limits->hardCeiling('max_concurrent'),
            'standard' => Arr::only(config('calling.defaults'), ['max_concurrent', 'daily_call_limit']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::query()->create($this->validated($request));

        return back()->with('success', "{$plan->name} is ".($plan->is_active ? 'on offer.' : 'saved, and hidden from customers.'));
    }

    public function update(Request $request, Plan $plan, CampaignLimits $limits): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));
        // What the plan allows changes for everyone on it. The price and credit they agreed to do not.
        Subscription::withoutGlobalScopes()->current()->where('plan_id', $plan->id)->pluck('team_id')
            ->each(fn (int $teamId) => $limits->applyToCampaigns($teamId));

        return back()->with('success', "{$plan->name} saved.");
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        $used = Subscription::withoutGlobalScopes()->where(fn ($q) => $q->where('plan_id', $plan->id)->orWhere('next_plan_id', $plan->id))->exists()
            || Payment::withoutGlobalScopes()->where('plan_id', $plan->id)->exists();
        if ($used) {
            return back()->with('error', 'Customers have used this plan, so it cannot be deleted. Hide it instead.');
        }
        $plan->delete();

        return back()->with('success', "{$plan->name} deleted.");
    }

    /** Puts a workspace on a plan without a payment here, for someone who paid another way. No plan ends the one it has. */
    public function assign(Request $request, Team $team, Subscriptions $subscriptions, Plans $plans): RedirectResponse
    {
        $id = $request->validate(['plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')]])['plan_id'] ?? null;
        if (! $id) {
            $now = $plans->current($team->id) ?? abort(404);
            $subscriptions->end($now);

            return back()->with('success', "{$team->name} is no longer on a plan.");
        }
        $plan = Plan::query()->findOrFail($id);
        $subscription = $subscriptions->begin($team->id, $plan, $plan->price_cents, $plan->credit_cents);

        return back()->with('success', "{$team->name} has {$plan->name} until ".$subscription->current_period_end->format('j F Y').'.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:160'],
            'price_cents' => ['required', 'integer', 'min:100', 'max:10000000'],
            'credit_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'price_cents_per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'rollover' => ['required', 'boolean'],
            'max_agents' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_concurrent' => ['nullable', 'integer', 'min:1', 'max:'.app(CampaignLimits::class)->hardCeiling('max_concurrent')],
            'daily_call_limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'own_number' => ['required', 'boolean'],
            'features' => ['nullable', 'array', 'max:12'],
            'features.*' => ['string', 'max:120'],
            'highlighted' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['price_cents' => 'price', 'credit_cents' => 'credit', 'price_cents_per_minute' => 'price per minute', 'max_agents' => 'AI agents', 'max_concurrent' => 'calls at once', 'daily_call_limit' => 'calls a day']);

        return $data;
    }
}
