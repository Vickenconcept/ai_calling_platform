<?php

namespace Database\Factories;

use App\Models\SystemFailure;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SystemFailure> */
class SystemFailureFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'fingerprint' => sha1(fake()->unique()->uuid()), 'part' => 'Payments',
            'message' => 'Could not be reached', 'location' => 'app/Calling/Payments/PaystackGateway.php:40', 'last_seen_at' => now(),
        ];
    }
}
