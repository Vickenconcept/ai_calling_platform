<?php

namespace App\Calling\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class PaystackGateway implements PaymentGateway
{
    public function label(): string
    {
        return 'Paystack';
    }

    public function configured(): bool
    {
        return filled(config('calling.payments.paystack.secret_key'));
    }

    public function currency(): string
    {
        return strtoupper((string) config('calling.payments.paystack.currency'));
    }

    public function start(Payment $payment, string $email, string $returnUrl): string
    {
        try {
            $response = $this->client()->post('/transaction/initialize', [
                'email' => $email,
                'amount' => $payment->charge_minor,
                'currency' => $payment->currency,
                'reference' => $payment->reference,
                'callback_url' => $returnUrl,
                'metadata' => ['payment_id' => $payment->id],
            ]);
        } catch (ConnectionException $e) {
            report($e);

            throw new PaymentException('Paystack could not be reached. Try again in a moment.');
        }

        $url = $response->json('data.authorization_url');
        if ($response->failed() || blank($url)) {
            report(new PaymentException('Paystack could not start a payment ('.$response->status().'): '.$response->json('message')));

            throw new PaymentException('The payment page could not be opened. Try again in a moment.');
        }

        return $url;
    }

    public function paid(Payment $payment): bool
    {
        try {
            $response = $this->client()->get('/transaction/verify/'.rawurlencode($payment->reference));
        } catch (ConnectionException $e) {
            report($e);

            throw new PaymentException('Paystack could not be reached.');
        }

        // Paystack answers 400 or 404 for a checkout nobody finished; only its own trouble is worth retrying.
        if ($response->serverError()) {
            report($e = new PaymentException('Paystack could not confirm the payment yet.'));

            throw $e;
        }

        $data = (array) $response->json('data');

        return $response->successful()
            && ($data['status'] ?? null) === 'success'
            && (int) ($data['amount'] ?? -1) === $payment->charge_minor
            && strtoupper((string) ($data['currency'] ?? '')) === $payment->currency;
    }

    public function savedCard(Payment $payment): ?array
    {
        $data = (array) $this->client()->get('/transaction/verify/'.rawurlencode($payment->reference))->throw()->json('data');
        $card = (array) ($data['authorization'] ?? []);
        if (! ($card['reusable'] ?? false) || blank($card['authorization_code'] ?? null) || blank($data['customer']['email'] ?? null)) {
            return null;
        }

        // The token only works together with the email it was made for.
        return ['token' => $card['authorization_code'], 'email' => $data['customer']['email'], 'last4' => $card['last4'] ?? null, 'brand' => $card['brand'] ?? null];
    }

    public function charge(Payment $payment, array $card): void
    {
        try {
            $response = $this->client()->post('/transaction/charge_authorization', [
                'email' => $card['email'],
                'amount' => $payment->charge_minor,
                'currency' => $payment->currency,
                'authorization_code' => $card['token'],
                'reference' => $payment->reference,
            ]);
        } catch (ConnectionException $e) {
            report($e);

            throw new PaymentException('Paystack could not be reached.');
        }
        if ($response->serverError()) {
            throw new PaymentException('Paystack could not charge the saved card ('.$response->status().').');
        }
    }

    public function webhookReference(Request $request): ?string
    {
        $secret = (string) config('calling.payments.paystack.secret_key');
        $signature = (string) $request->header('X-Paystack-Signature');
        abort_unless($secret !== '' && hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature), 401);

        return $request->json('event') === 'charge.success' ? (string) $request->json('data.reference') : null;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.paystack.co')
            ->withToken((string) config('calling.payments.paystack.secret_key'))
            ->acceptJson()->asJson()->timeout(20);
    }
}
