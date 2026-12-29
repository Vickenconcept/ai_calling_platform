<?php

namespace App\Jobs;

use App\Calling\Campaigns\CampaignScheduler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;

class DispatchDueCampaignsJob implements ShouldQueue
{
    use Queueable;

    /** When the background work last ran, shown on the admin's Errors page. */
    public const LAST_RUN = 'calling:background:last_run';

    public function __construct()
    {
        $this->onQueue(config('calling.queues.campaigns'));
    }

    /** One at a time, however many workers there are: the next minute's run picks up the rest. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('campaigns'))->dontRelease()->expireAfter(600)];
    }

    public function handle(CampaignScheduler $scheduler): void
    {
        Cache::put(self::LAST_RUN, now()->toIso8601String(), now()->addDays(7));
        $scheduler->dispatchDue();
    }
}
