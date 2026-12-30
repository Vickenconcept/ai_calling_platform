<?php

namespace App\Calling\Billing;

use App\Calling\Campaigns\CampaignLimits;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageEntry;
use Illuminate\Support\Facades\DB;

/**
 * Starts, renews and ends the plan of a workspace. Every paid month adds the plan's credit to the one balance calls
 * are paid from, next to any extra credit bought. What is left of the plan's own credit goes when its month ends,
 * unless the plan keeps it. Extra credit always stays.
 */
class Subscriptions
{
    public function __construct(private readonly Credits $credits, private readonly CampaignLimits $limits) {}

    /** @param  array<string, string|null>|null  $card  what the gateway gave to charge this card again */
    public function paid(Payment $payment, ?array $card): void
    {
        $this->begin($payment->team_id, Plan::query()->findOrFail($payment->plan_id), $payment->amount_cents, (int) $payment->plan_credit_cents, $card, $payment->gateway);
    }

    /**
     * Gives one month of a plan from now, or one more month when it is the plan already running. Moving to another
     * plan in the middle of a month starts a new month today and keeps the credit that was left.
     *
     * @param  array<string, string|null>|null  $card
     */
    public function begin(int $teamId, Plan $plan, int $priceCents, int $creditCents, ?array $card = null, ?string $gateway = null): Subscription
    {
        $subscription = DB::transaction(function () use ($teamId, $plan, $priceCents, $creditCents, $card, $gateway) {
            $subscription = Subscription::withoutGlobalScopes()->lockForUpdate()->firstOrNew(['team_id' => $teamId]);
            $running = $subscription->exists && $subscription->isCurrent();
            $over = $running && $subscription->monthIsOver();
            if ($over) {
                $this->expireUnused($subscription);
            }

            $from = $running && ($over || $subscription->plan_id === $plan->id) ? $subscription->current_period_end : now();
            $end = $from->copy()->addMonthNoOverflow();
            $subscription->fill([
                'plan_id' => $plan->id, 'next_plan_id' => null, 'status' => 'active',
                'price_cents' => $priceCents, 'credit_cents' => $creditCents,
                'current_period_start' => now(), 'current_period_end' => $end->isFuture() ? $end : now()->addMonthNoOverflow(),
                'cancelled_at' => null, 'reminded_at' => null, 'past_due_since' => null,
                ...($card ? ['card' => $card, 'gateway' => $gateway] : []),
            ])->save();
            if ($creditCents > 0) {
                $this->credits->grant($teamId, $creditCents, "{$plan->name} plan, credit until ".$subscription->current_period_end->format('j M Y'));
            }

            return $subscription;
        });
        $this->limits->applyToCampaigns($teamId);

        return $subscription;
    }

    /** Stops the plan now: its leftover credit goes, extra credit stays, and the card is forgotten. */
    public function end(Subscription $subscription): void
    {
        DB::transaction(function () use ($subscription) {
            $locked = Subscription::withoutGlobalScopes()->lockForUpdate()->findOrFail($subscription->id);
            if (! $locked->isCurrent()) {
                return;
            }
            $this->expireUnused($locked);
            $locked->update(['status' => 'ended', 'next_plan_id' => null, 'card' => null]);
        });
        $subscription->refresh();
        $this->limits->applyToCampaigns($subscription->team_id);
    }

    /** Calls and rent use the plan's credit first, so what they did not use of it is what is left. */
    private function expireUnused(Subscription $subscription): void
    {
        if ($subscription->plan->rollover) {
            return;
        }
        $used = -(int) UsageEntry::withoutGlobalScopes()->where('team_id', $subscription->team_id)
            ->whereIn('type', ['call_minutes', 'number_rental'])->where('created_at', '>=', $subscription->current_period_start)->sum('amount_cents');
        $left = min($subscription->credit_cents - $used, $this->credits->balanceCents($subscription->team_id));
        if ($left > 0) {
            UsageEntry::withoutGlobalScopes()->create([
                'team_id' => $subscription->team_id, 'type' => 'plan_expiry', 'quantity' => 0, 'amount_cents' => -$left,
                'description' => "Unused {$subscription->plan->name} plan credit, month ended",
            ]);
        }
    }
}
