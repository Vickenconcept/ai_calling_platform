<?php

namespace App\Http\Controllers;

use App\Calling\Payments\Payments;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A gateway telling us money arrived, in case the customer never came back to the site. */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, Payments $payments, string $gateway): Response
    {
        $handler = $payments->gateway($gateway);
        abort_unless($handler !== null, 404);

        $reference = $handler->webhookReference($request);
        $payment = $reference ? Payment::withoutGlobalScopes()->where('reference', $reference)->where('gateway', $gateway)->first() : null;
        // A failure here answers 500, so the gateway sends the notice again.
        if ($payment) {
            $payments->confirm($payment);
        }

        return response('ok');
    }
}
