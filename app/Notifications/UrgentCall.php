<?php

namespace App\Notifications;

use App\Models\Call;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UrgentCall extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $points  What was raised, without names or numbers. */
    public function __construct(public Call $call, public array $points)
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
        $mail = (new MailMessage)->subject('A call needs your attention today');

        foreach ($this->points ?: ['Open the call to see what was said.'] as $point) {
            $mail->line($point);
        }

        return $mail->action('Open the call', route('calling.calls.show', ['current_team' => $this->call->team->slug, 'call' => $this->call->id]));
    }
}
