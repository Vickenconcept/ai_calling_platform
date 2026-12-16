<?php

namespace Database\Factories;

use App\Models\InsightMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InsightMessage> */
class InsightMessageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['role' => 'user', 'content' => fake()->sentence()];
    }
}
