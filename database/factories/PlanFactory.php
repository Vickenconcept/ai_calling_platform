<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => 'Plan '.fake()->unique()->numberBetween(1, 100000), 'price_cents' => 2000, 'credit_cents' => 1500];
    }
}
