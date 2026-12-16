<?php

namespace Database\Factories;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'gateway' => 'paystack',
            'reference' => 'pay-'.Str::lower(Str::random(20)),
            'amount_cents' => 1000,
            'charge_minor' => 1_400_000,
            'currency' => 'NGN',
        ];
    }
}
