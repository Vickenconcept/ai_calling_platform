<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Not queued: the person is looking at the screen that asks for it. */
class SignInCode extends Notification
{
    public function __construct(public string $code, public int $minutes) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->code} is your ".config('app.name').' code')
            ->line('Enter this code in the app to continue:')
            ->line("**{$this->code}**")
            ->line("It works for {$this->minutes} minutes. Never give it to anyone, not even to us.")
            ->line('If you did not ask for it, change your password.');
    }
}
