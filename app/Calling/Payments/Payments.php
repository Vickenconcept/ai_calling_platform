<?php

namespace App\Calling\Payments;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Subscriptions;
use App\Jobs\RenewNumberRentalsJob;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Paying for a plan or for extra credit: opens a checkout, and gives what was bought once the gateway confirms the money. */
class Payments
{
    public function __construct(private readonly Credits $credits, private readonly Subscriptions $subscriptions) {}

    public function gateway(string $key): ?PaymentGateway
    {
        $class = config('calling.payments.gateways')[$key] ?? null;

        return $class ? app($class) : null;
    }

    /**
     * The gateways that can take money now.
     *
     * @return list<array{key: string, label: string, currency: string, per_usd: float}>
     */
    public function available(): array
    {
        $ready = [];
        foreach (array_keys(config('calling.payments.gateways')) as $key) {
            $gateway = $this->gateway($key);
            $rate = $gateway ? $this->rate($gateway->currency()) : 0;
            if ($gateway?->configured() && $rate > 0) {
                $ready[] = ['key' => $key, 'label' => $gateway->label(), 'currency' => $gateway->currency(), 'per_usd' => $rate];
            }
        }

        return $ready;
    }

    /** Returns the gateway page to send the customer to. */
    public function begin(int $teamId, int $userId, string $email, string $key, int $cents, string $returnUrl): string
    {
        $payment = $this->open($key, $cents, ['team_id' => $teamId, 'user_id' => $userId]);

        return $this->gateway($key)->start($payment, $email, $returnUrl);
    }

    /** Returns the gateway page where one month of the plan is paid for. */
    public function beginPlan(int $teamId, int $userId, string $email, string $key, Plan $plan, int $priceCents, int $creditCents, string $returnUrl): string
    {
        $payment = $this->open($key, $priceCents, [
            'team_id' => $teamId, 'user_id' => $userId, 'purpose' => 'plan', 'plan_id' => $plan->id, 'plan_credit_cents' => $creditCents,
        ]);

        return $this->gateway($key)->start($payment, $email, $returnUrl);
    }

    /**
     * Takes the next month of a plan from the saved card. False when the card said no.
     *
     * @throws PaymentException when it is not known whether the money was taken
     */
    public function chargeSaved(Subscription $subscription, Plan $plan, int $priceCents, int $creditCents): bool
    {
        if (! $this->usable((string) $subscription->gateway)) {
            return false;
        }
        $payment = $this->open($subscription->gateway, $priceCents, [
            'team_id' => $subscription->team_id, 'purpose' => 'renewal', 'plan_id' => $plan->id, 'plan_credit_cents' => $creditCents,
        ]);
        $this->gateway($subscription->gateway)->charge($payment, $subscription->card);

        return $this->confirm($payment);
    }

    private function usable(string $key): bool
    {
        $gateway = $this->gateway($key);

        return $gateway?->configured() && $this->rate($gateway->currency()) > 0;
    }

    /** @param  array<string, mixed>  $for */
    private function open(string $key, int $cents, array $for): Payment
    {
        if (! $this->usable($key)) {
            throw new PaymentException('That way of paying is not available.');
        }
        $gateway = $this->gateway($key);

        return Payment::withoutGlobalScopes()->create($for + [
            'gateway' => $key,
            'reference' => 'pay-'.Str::lower(Str::random(24)),
            'amount_cents' => $cents,
            // Cents of a dollar to the smallest unit of the charged currency (kobo, pesewa...).
            'charge_minor' => (int) round($cents * $this->rate($gateway->currency())),
            'currency' => $gateway->currency(),
            'status' => 'pending',
        ]);
    }

    /** Safe to call any number of times: what was bought is given once, and only for money the gateway confirms. */
    public function confirm(Payment $payment): bool
    {
        if ($payment->status === 'paid') {
            return true;
        }
        if (! $this->gateway($payment->gateway)?->paid($payment)) {
            return false;
        }

        // Without a card on file the plan still starts; it is then paid by hand next month.
        $card = $payment->purpose === 'plan' ? rescue(fn () => $this->gateway($payment->gateway)->savedCard($payment)) : null;

        DB::transaction(function () use ($payment, $card) {
            $locked = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status === 'paid') {
                return;
            }
            $locked->update(['status' => 'paid', 'paid_at' => now()]);
            if ($locked->plan_id) {
                $this->subscriptions->paid($locked, $card);

                return;
            }
            $this->credits->grant($locked->team_id, $locked->amount_cents, $this->gateway($locked->gateway)->label().' payment');
        });
        // A number resting for unpaid rent comes back as soon as there is credit. Trouble here never undoes the payment.
        rescue(fn () => RenewNumberRentalsJob::dispatch());

        return true;
    }

    /**
     * Payments whose customer never came back and whose notice never arrived. Checkouts nobody finished are asked
     * about for a day, then left alone.
     */
    public function confirmPending(): void
    {
        $pending = Payment::withoutGlobalScopes()->where('status', 'pending')
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(10)]);

        foreach ($pending->lazyById(100) as $payment) {
            try {
                $this->confirm($payment);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function rate(string $currency): float
    {
        return (float) (config('calling.payments.per_usd')[$currency] ?? 0);
    }
}
