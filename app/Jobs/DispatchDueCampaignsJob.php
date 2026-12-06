<?php

namespace App\Jobs;

use App\Calling\Campaigns\CampaignScheduler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchDueCampaignsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.campaigns'));
    }

    public function handle(CampaignScheduler $scheduler): void
    {
        $scheduler->dispatchDue();
    }
}
