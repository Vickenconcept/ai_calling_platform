<?php

namespace App\Jobs;

use App\Calling\Outbox\OutboxDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchOutboxJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.billing'));
    }

    public function handle(OutboxDispatcher $dispatcher): void
    {
        $dispatcher->dispatchPending();
    }
}
