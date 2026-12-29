<?php

namespace App\Jobs;

use App\Calling\Numbers\NumberRentals;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RenewNumberRentalsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.billing'));
    }

    public function handle(NumberRentals $rentals): void
    {
        $rentals->renewDue();
    }
}
