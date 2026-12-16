<?php

namespace App\Jobs;

use App\Calling\Appointments\AppointmentReminders;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAppointmentRemindersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue(config('calling.queues.notifications'));
    }

    public function handle(AppointmentReminders $reminders): void
    {
        $reminders->sendDue();
    }
}
