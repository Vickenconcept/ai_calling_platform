<?php

namespace App\Calling\Support;

use App\Jobs\DispatchDueCampaignsJob;
use Illuminate\Support\Facades\Cache;

/**
 * Whether the work behind the scenes is running, and which half has stopped: the scheduler that starts it
 * every minute, or the queue worker that does it. Campaigns, billing and reports wait on both.
 */
class BackgroundWork
{
    /** When the scheduler last ticked. Written by the scheduler itself, without the queue. */
    private const LAST_TICK = 'calling:background:last_tick';

    public static function tick(): void
    {
        Cache::put(self::LAST_TICK, now()->toIso8601String(), now()->addDays(7));
    }

    public static function running(): bool
    {
        return self::recent(DispatchDueCampaignsJob::LAST_RUN);
    }

    /** @return array{running: bool, stopped: 'scheduler'|'worker'|null, command: string} */
    public static function status(): array
    {
        $running = self::running();
        // Each deploy has its own folder; the server must be pointed at the one that is always the newest.
        $folder = preg_replace('#/releases/[^/]+$#', '/current', str_replace('\\', '/', base_path()));

        return [
            'running' => $running,
            'stopped' => $running ? null : (self::recent(self::LAST_TICK) ? 'worker' : 'scheduler'),
            'command' => "php {$folder}/artisan schedule:run",
        ];
    }

    private static function recent(string $key): bool
    {
        $at = Cache::get($key);

        return $at !== null && now()->subMinutes(5)->lessThan($at);
    }
}
