<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Billing\Plans;
use App\Calling\Payments\PaymentException;
use App\Calling\Payments\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    /** Dollars that can be bought at once. */
    public const MIN = 2;

    public const MAX = 1000;

    public function store(Request $request, Payments $payments, Plans $plans): Response
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.self::MIN, 'max:'.self::MAX],
            'gateway' => ['required', 'string', 'max:30'],
        ]);
        $team = $request->attributes->get('team');

        if ($plans->needsPlan($team->id)) {
            throw ValidationException::withMessages(['amount' => 'Choose a plan first. Extra credit goes on top of it.']);
        }

        try {
            $url = $payments->begin(
                $team->id, $request->user()->id, $request->user()->email, $data['gateway'],
                (int) round($data['amount'] * 100),
                route('calling.billing.return', ['current_team' => $team->slug]),
            );
        } catch (PaymentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        // A full page visit: the checkout lives on the gateway's site.
        return Inertia::location($url);
    }

    /** Where the gateway sends the customer back. What the address says is checked with the gateway. */
    public function show(Request $request, Payments $payments): RedirectResponse
    {
        $team = $request->attributes->get('team');
        $payment = Payment::query()->where('reference', $request->string('reference')->value())->firstOrFail();
        $billing = to_route('calling.billing.index', ['current_team' => $team->slug]);

        try {
            return $payments->confirm($payment)
                ? $billing->with('success', $payment->plan_id ? 'Payment received. Your plan is on and its credit is added.' : 'Payment received. Your credit is added.')
                : $billing->with('error', 'That payment was not completed. Nothing was added.');
        } catch (PaymentException $e) {
            report($e);

            return $billing->with('error', 'We could not confirm the payment yet. What you paid for appears once it is confirmed.');
        }
    }
}
