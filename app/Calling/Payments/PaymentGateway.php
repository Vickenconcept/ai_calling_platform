<?php

namespace App\Calling\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A way to pay for call credit. To add one, implement this and list it in config('calling.payments.gateways').
 * The customer pays on the gateway's own page: card details never reach this application.
 */
interface PaymentGateway
{
    public function label(): string;

    /** Whether its keys are set. */
    public function configured(): bool;

    /** The currency it charges in, e.g. NGN. */
    public function currency(): string;

    /**
     * Opens a checkout and returns the address to send the customer to.
     *
     * @throws PaymentException
     */
    public function start(Payment $payment, string $email, string $returnUrl): string;

    /**
     * Asks the gateway itself whether this payment was made in full.
     *
     * @throws PaymentException when the gateway could not be asked
     */
    public function paid(Payment $payment): bool;

    /**
     * What is needed to charge the same card again for a confirmed payment, or null when it was paid in a way that
     * cannot be repeated, such as a bank transfer. Never the card number.
     *
     * @return array<string, string|null>|null always with last4 when a card was used
     */
    public function savedCard(Payment $payment): ?array;

    /**
     * Asks for money from a saved card. Whether it arrived is what paid() says afterwards.
     *
     * @param  array<string, string|null>  $card
     *
     * @throws PaymentException when the gateway could not be asked
     */
    public function charge(Payment $payment, array $card): void;

    /**
     * The reference a signed "money received" notice is about, or null for any other notice.
     * A notice that is not signed by the gateway is refused with a 401.
     */
    public function webhookReference(Request $request): ?string;
}
