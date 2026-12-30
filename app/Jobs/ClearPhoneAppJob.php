<?php

namespace App\Jobs;

use App\Models\MobileChallenge;
use App\Models\MobileRequest;
use App\Models\MobileSession;
use App\Models\Team;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Once a day: throws away spent codes, ended sign-ins and old request keys, and erases deleted workspaces whose time is up. */
class ClearPhoneAppJob implements ShouldQueue
{
    use Queueable;

    /** Phones may send a change again for seven days. */
    private const KEEP_REQUESTS_DAYS = 8;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.notifications'));
    }

    public function handle(): void
    {
        MobileChallenge::query()->where('expires_at', '<', now()->subHour())->delete();
        MobileRequest::query()->where('created_at', '<', now()->subDays(self::KEEP_REQUESTS_DAYS))->delete();
        MobileSession::query()->where('expires_at', '<', now())->eachById(fn (MobileSession $session) => $session->delete());

        // Everything in a workspace goes with it. One that fails does not hold back the others.
        Team::onlyTrashed()->where('erase_after', '<', now())->eachById(fn (Team $team) => rescue(fn () => $team->forceDelete()));
    }
}
