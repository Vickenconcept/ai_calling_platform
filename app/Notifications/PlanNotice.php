<?php

namespace App\Notifications;

use App\Calling\Payments\PlanRenewals;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Everything a customer hears by email about the monthly payment of their plan. */
class PlanNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  'renews_soon'|'pay_soon'|'card_failed'|'pay_now'|'ended'  $what */
    public function __construct(public string $what, public string $plan, public int $cents, public string $date, public ?string $last4, public string $teamSlug)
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
        $price = '$'.number_format($this->cents / 100, 2);
        $card = $this->last4 ? "your card ending {$this->last4}" : 'your card';
        $grace = PlanRenewals::GRACE_DAYS;

        [$subject, $line, $button] = match ($this->what) {
            'renews_soon' => ["Your {$this->plan} plan renews on {$this->date}", "We will charge {$price} to {$card} on {$this->date}. There is nothing to do. To stop or change the plan, open Billing before then.", 'Open billing'],
            'pay_soon' => ["Your {$this->plan} plan ends on {$this->date}", "Pay {$price} to keep it for another month. No card is saved, so it does not renew by itself.", 'Pay for next month'],
            'card_failed' => ["We could not renew your {$this->plan} plan", "The payment of {$price} from {$card} did not go through. We try once a day for {$grace} days. You can also pay another way now.", 'Pay now'],
            'pay_now' => ["Your {$this->plan} plan is due", "Pay {$price} within {$grace} days to keep your plan and its credit.", 'Pay now'],
            'ended' => ["Your {$this->plan} plan has ended", 'The payment was not made, so the plan has stopped. Your agents, contacts and call history are still here, and extra credit you bought is kept.', 'Choose a plan'],
        };

        return (new MailMessage)->subject($subject)->line($line)
            ->action($button, route('calling.billing.index', ['current_team' => $this->teamSlug]));
    }
}
