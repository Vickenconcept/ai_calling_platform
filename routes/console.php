<?php

use App\Calling\Support\BackgroundWork;
use App\Jobs\ClearPhoneAppJob;
use App\Jobs\DispatchDueCampaignsJob;
use App\Jobs\DispatchOutboxJob;
use App\Jobs\ReconcilePaymentsJob;
use App\Jobs\RenewNumberRentalsJob;
use App\Jobs\RenewPlansJob;
use App\Jobs\SendAppointmentRemindersJob;
use App\Jobs\SendWeeklyReportsJob;
use App\Jobs\SyncNumberOrdersJob;
use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

// Horizon's graphs. Only there when the queue is on Redis, which Horizon needs.
Schedule::command('horizon:snapshot')->everyFiveMinutes()->when(fn (): bool => config('queue.default') === 'redis');
// Shows that the scheduler itself is alive, whatever the queue worker does.
Schedule::call(fn () => BackgroundWork::tick())->everyMinute()->name('background-tick');
Schedule::job(new DispatchDueCampaignsJob)->everyMinute()->withoutOverlapping();
Schedule::job(new DispatchOutboxJob)->everyMinute()->withoutOverlapping();
Schedule::job(new RenewNumberRentalsJob)->hourly()->withoutOverlapping();
Schedule::job(new RenewPlansJob)->hourly()->withoutOverlapping();
Schedule::job(new ReconcilePaymentsJob)->hourly()->withoutOverlapping();
Schedule::job(new SyncNumberOrdersJob)->everyFiveMinutes()->withoutOverlapping();
// Sends each workspace its report on Monday morning in its own country.
Schedule::job(new SendAppointmentRemindersJob)->hourly()->withoutOverlapping();
Schedule::job(new SendWeeklyReportsJob)->hourly()->withoutOverlapping();
// What the phone app no longer needs, and workspaces whose owner deleted their account.
Schedule::job(new ClearPhoneAppJob)->daily()->withoutOverlapping();
// Starter-kit housekeeping: drop team invitations that have expired.
Schedule::call(fn () => TeamInvitation::query()->whereNotNull('expires_at')->where('expires_at', '<', now())->delete())->daily()->name('prune-expired-team-invitations');
