<?php

namespace App\Jobs;

use App\Calling\Payments\Payments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcilePaymentsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.billing'));
    }

    public function handle(Payments $payments): void
    {
        $payments->confirmPending();
    }
}
