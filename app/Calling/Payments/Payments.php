<?php

namespace App\Calling\Payments;

use App\Calling\Billing\Credits;
use App\Jobs\RenewNumberRentalsJob;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Buying call credit: opens a checkout, and adds the credit once the gateway confirms the money. */
class Payments
{
    public function __construct(private readonly Credits $credits) {}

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
        $gateway = $this->gateway($key);
        if (! $gateway?->configured() || $this->rate($gateway->currency()) <= 0) {
            throw new PaymentException('That way of paying is not available.');
        }

        $payment = Payment::withoutGlobalScopes()->create([
            'team_id' => $teamId,
            'user_id' => $userId,
            'gateway' => $key,
            'reference' => 'pay-'.Str::lower(Str::random(24)),
            'amount_cents' => $cents,
            // Cents of a dollar to the smallest unit of the charged currency (kobo, pesewa...).
            'charge_minor' => (int) round($cents * $this->rate($gateway->currency())),
            'currency' => $gateway->currency(),
        ]);

        return $gateway->start($payment, $email, $returnUrl);
    }

    /** Safe to call any number of times: the credit is added once, and only for money the gateway confirms. */
    public function confirm(Payment $payment): bool
    {
        if ($payment->status === 'paid') {
            return true;
        }
        if (! $this->gateway($payment->gateway)?->paid($payment)) {
            return false;
        }

        DB::transaction(function () use ($payment) {
            $locked = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status === 'paid') {
                return;
            }
            $locked->update(['status' => 'paid', 'paid_at' => now()]);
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
