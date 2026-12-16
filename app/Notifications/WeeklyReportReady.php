<?php

namespace App\Notifications;

use App\Models\WeeklyReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WeeklyReportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WeeklyReport $report)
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
        $data = $this->report->data;
        $week = $data['week'];
        $before = $data['before'];

        $mail = (new MailMessage)
            ->subject('Your week in calls')
            ->line("Calls: {$week['calls']} ({$before['calls']} the week before). Answered: {$week['answered']} ({$before['answered']}).")
            ->line("Complaints: {$week['complaints']} ({$before['complaints']}). Appointments: {$week['appointments']} ({$before['appointments']}).");

        foreach ($data['issues'] as $issue) {
            $kind = $issue['kind'] === 'unanswered' ? 'unanswered question' : $issue['kind'];
            $mail->line(ucfirst($issue['topic'])." ({$kind}): {$issue['week']} this week, {$issue['before']} the week before.");
        }
        foreach ($data['fixed'] as $fixed) {
            $mail->line(ucfirst($fixed['topic']).($fixed['since'] ? ": came back {$fixed['since']} times since you marked it fixed." : ': quiet since you marked it fixed.'));
        }
        if ($advice = $data['advice'] ?? null) {
            $mail->line("What you can do about {$advice['topic']}:");
            foreach ($advice['actions'] as $action) {
                $mail->line("- {$action}");
            }
        }

        return $mail->action('Open the Command Center', route('calling.insights.index', ['current_team' => $this->report->team->slug]));
    }
}
