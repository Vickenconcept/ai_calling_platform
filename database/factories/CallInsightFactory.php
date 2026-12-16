<?php

namespace Database\Factories;

use App\Models\CallInsight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The call and workspace are given by the caller: calls have no factory.
 *
 * @extends Factory<CallInsight>
 */
class CallInsightFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'kind' => 'complaint',
            'topic' => 'waiting time',
            'detail' => fake()->sentence(),
            'quote' => fake()->sentence(),
            'severity' => 'medium',
            'occurred_at' => now(),
        ];
    }
}
