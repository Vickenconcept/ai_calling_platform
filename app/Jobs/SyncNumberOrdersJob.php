<?php

namespace App\Jobs;

use App\Calling\Numbers\NumberOrders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncNumberOrdersJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.telephony'));
    }

    public function handle(NumberOrders $orders): void
    {
        $orders->sync();
    }
}
