<?php

namespace Database\Factories;

use App\Models\CallIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CallIssue> */
class CallIssueFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['kind' => 'complaint', 'topic' => 'waiting time', 'status' => 'open'];
    }
}
