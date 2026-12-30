<?php

namespace App\Calling\Payments;

use App\Calling\Billing\Subscriptions;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Team;
use App\Notifications\PlanNotice;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Moves plans on when their month is over: charges the saved card, or asks for payment when there is none. A plan that
 * is not paid keeps working for a few days, with one try at the card a day, and then ends.
 */
class PlanRenewals
{
    public const GRACE_DAYS = 3;

    public const REMIND_DAYS = 3;

    public function __construct(private readonly Payments $payments, private readonly Subscriptions $subscriptions) {}

    /** One workspace failing does not stop the others. */
    public function run(): void
    {
        $soon = Subscription::withoutGlobalScopes()->where('status', 'active')->whereNull('cancelled_at')->whereNull('reminded_at')
            ->whereBetween('current_period_end', [now(), now()->addDays(self::REMIND_DAYS)]);
        $this->each($soon, $this->remind(...));

        $this->each(Subscription::withoutGlobalScopes()->current()->where('current_period_end', '<=', now()), $this->renew(...));
    }

    /** @param  Builder<Subscription>  $query */
    private function each(Builder $query, callable $do): void
    {
        foreach ($query->with(['plan', 'nextPlan'])->lazyById(100) as $subscription) {
            try {
                $do($subscription);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function remind(Subscription $subscription): void
    {
        $subscription->update(['reminded_at' => now()]);
        $this->tell($subscription, $subscription->card ? 'renews_soon' : 'pay_soon');
    }

    private function renew(Subscription $subscription): void
    {
        // Cancelled, deleted or suspended: nobody is charged.
        if ($subscription->cancelled_at || ! Team::query()->mayCall()->whereKey($subscription->team_id)->exists()) {
            $this->subscriptions->end($subscription);

            return;
        }

        // An earlier try may have gone through without us hearing of it. If the gateway cannot say, this throws and
        // the card is left alone until it can.
        $last = Payment::withoutGlobalScopes()->where('team_id', $subscription->team_id)->where('purpose', 'renewal')
            ->where('created_at', '>=', $subscription->current_period_end)->latest('id')->first();
        if ($last && $last->status === 'pending' && $this->payments->confirm($last)) {
            return;
        }

        [$plan, $price, $credit] = self::nextMonth($subscription);
        if ($subscription->card && (! $last || $last->created_at->lessThan(now()->subHours(22)))
            && $this->payments->chargeSaved($subscription, $plan, $price, $credit)) {
            return;
        }

        if (! $subscription->past_due_since) {
            $subscription->update(['status' => 'past_due', 'past_due_since' => now()]);
            $this->tell($subscription, $subscription->card ? 'card_failed' : 'pay_now');
        } elseif ($subscription->past_due_since->lessThanOrEqualTo(now()->subDays(self::GRACE_DAYS))) {
            $this->tell($subscription, 'ended');
            $this->subscriptions->end($subscription);
        }
    }

    /**
     * The plan, price and credit of the month to come: what was agreed, or the plan they chose to move to.
     *
     * @return array{0: Plan, 1: int, 2: int}
     */
    public static function nextMonth(Subscription $subscription): array
    {
        return $subscription->nextPlan
            ? [$subscription->nextPlan, $subscription->nextPlan->price_cents, $subscription->nextPlan->credit_cents]
            : [$subscription->plan, $subscription->price_cents, $subscription->credit_cents];
    }

    private function tell(Subscription $subscription, string $what): void
    {
        $team = Team::query()->find($subscription->team_id);
        [$plan, $price] = self::nextMonth($subscription);
        $team?->owner()?->notify(new PlanNotice($what, $plan->name, $price, $subscription->current_period_end->format('j F Y'), $subscription->card['last4'] ?? null, $team->slug));
    }
}
