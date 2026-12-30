<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Billing\Plans;
use App\Calling\Billing\Subscriptions;
use App\Calling\Payments\PaymentException;
use App\Calling\Payments\Payments;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Choosing, changing and stopping the workspace's plan. */
class PlanController extends Controller
{
    public function __construct(private readonly Plans $plans) {}

    /**
     * A dearer plan is paid for and starts now. A cheaper one waits for the month already paid to finish. The plan
     * already running can be paid by hand when no card renews it.
     */
    public function store(Request $request, Payments $payments): Response
    {
        $data = $request->validate(['plan_id' => ['required', 'integer'], 'gateway' => ['nullable', 'string', 'max:30']]);
        $team = $request->attributes->get('team');
        $now = $this->plans->current($team->id);
        $plan = Plan::query()->find($data['plan_id']);
        // A plan no longer on offer can still be kept by whoever has it.
        if (! $plan || (! $plan->is_active && ! in_array($plan->id, [$now?->plan_id, $now?->next_plan_id], true))) {
            throw ValidationException::withMessages(['plan' => 'That plan is not on offer.']);
        }

        [$price, $credit] = [$plan->price_cents, $plan->credit_cents];
        if ($now && $now->plan_id === $plan->id) {
            [$price, $credit] = [$now->price_cents, $now->credit_cents];
            if (! $now->monthIsOver() && ($now->next_plan_id || $now->cancelled_at)) {
                $now->update(['next_plan_id' => null, 'cancelled_at' => null]);

                return back()->with('success', "You stay on {$plan->name}.");
            }
            if (! $now->monthIsOver() && $now->card) {
                throw ValidationException::withMessages(['plan' => 'You are on this plan already. It renews by itself.']);
            }
        } elseif ($now && ! $now->monthIsOver() && $plan->price_cents <= $now->price_cents) {
            $now->update(['next_plan_id' => $plan->id, 'cancelled_at' => null]);

            return back()->with('success', "You move to {$plan->name} on ".$now->current_period_end->format('j F').'.');
        }

        try {
            $url = $payments->beginPlan(
                $team->id, $request->user()->id, $request->user()->email, (string) ($data['gateway'] ?? ''), $plan, $price, $credit,
                route('calling.billing.return', ['current_team' => $team->slug]),
            );
        } catch (PaymentException $e) {
            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }

        return Inertia::location($url);
    }

    /** The month already paid is still theirs. */
    public function destroy(Request $request, Subscriptions $subscriptions): RedirectResponse
    {
        $now = $this->currentOrFail($request);
        if ($now->monthIsOver()) {
            $subscriptions->end($now);

            return back()->with('success', 'Your plan has ended.');
        }
        $now->update(['cancelled_at' => now(), 'next_plan_id' => null]);

        return back()->with('success', 'Your plan will not renew. It works until '.$now->current_period_end->format('j F Y').'.');
    }

    private function currentOrFail(Request $request): Subscription
    {
        return $this->plans->current($request->attributes->get('team')->id) ?? abort(404);
    }
}
