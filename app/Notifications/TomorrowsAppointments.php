<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TomorrowsAppointments extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public string $teamSlug, public string $day, public array $lines)
    {
        $this->onQueue(config('calling.queues.notifications'));
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->lines);
        $mail = (new MailMessage)->subject($count === 1 ? "1 appointment on {$this->day}" : "{$count} appointments on {$this->day}");

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Open appointments', route('calling.appointments.index', ['current_team' => $this->teamSlug]));
    }
}
