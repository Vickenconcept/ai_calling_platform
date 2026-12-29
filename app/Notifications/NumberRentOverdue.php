<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NumberRentOverdue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $e164, public int $cents, public string $teamSlug)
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
        return (new MailMessage)
            ->subject("Add credit to keep using {$this->e164}")
            ->line('The monthly price of your number '.$this->e164.' is $'.number_format($this->cents / 100, 2).', and your balance does not cover it.')
            ->line('The number is still yours. Your calls do not go out from it until you add credit; then it is switched on again by itself.')
            ->action('Add credit', route('calling.billing.index', ['current_team' => $this->teamSlug]));
    }
}
