<?php

namespace App\Jobs;

use App\Calling\Outbox\OutboxDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class DispatchOutboxJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.billing'));
    }

    /** One at a time, however many workers there are: the next minute's run picks up the rest. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('outbox'))->dontRelease()->expireAfter(600)];
    }

    public function handle(OutboxDispatcher $dispatcher): void
    {
        $dispatcher->dispatchPending();
    }
}
