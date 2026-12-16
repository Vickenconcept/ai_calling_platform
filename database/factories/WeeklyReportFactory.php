<?php

namespace Database\Factories;

use App\Models\WeeklyReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WeeklyReport> */
class WeeklyReportFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['week_start' => now()->startOfWeek()->toDateString(), 'data' => ['week' => [], 'before' => [], 'issues' => [], 'fixed' => []]];
    }
}
