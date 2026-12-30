<?php

namespace App\Calling\Alerts;

use App\Calling\Billing\Credits;
use App\Jobs\SendPushJob;
use App\Models\AppNotification;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells a workspace's people what needs them: a line in the app's notification list and an alert on their phones,
 * for each person who has that switch on. Nothing here may break the work that called it.
 */
class AppAlerts
{
    /** Each switch in the app's settings, and whether it starts on. */
    public const SWITCHES = ['attention' => true, 'calls' => true, 'campaigns' => true, 'credit' => true, 'weekly' => false];

    private const SWITCH_OF = ['attention' => 'attention', 'missed' => 'calls', 'campaign' => 'campaigns', 'credit' => 'credit', 'weekly' => 'weekly'];

    public function __construct(private readonly Credits $credits) {}

    /** @return array<string, bool> */
    public static function settingsOf(User $user): array
    {
        return array_replace(self::SWITCHES, array_intersect_key((array) $user->notification_settings, self::SWITCHES));
    }

    public function callEnded(Call $call): void
    {
        $this->quietly(function () use ($call) {
            $missed = $call->direction === 'inbound' && $call->outcome === 'no_answer';
            if ($call->is_test || (! $missed && ! $call->needsPerson())) {
                return;
            }
            $type = $call->needsPerson() ? 'attention' : 'missed';
            // Heard of twice: once when it ends and again when it has been read.
            if (AppNotification::withoutGlobalScopes()->where('call_id', $call->id)->where('type', $type)->exists()) {
                return;
            }
            $name = Contact::withoutGlobalScopes()->whereKey($call->contact_id)->value('name') ?: $call->to_number;

            $type === 'attention'
                ? $this->tell($call->team_id, $type, "{$name} needs a person", Str::limit((string) $call->summary, 240) ?: 'They asked to be called back.', 'Open the app to see what they need.', $call)
                : $this->tell($call->team_id, $type, "Missed call from {$name}", 'Nobody answered. Call them back when you can.', call: $call);
        });
    }

    public function campaignFinished(Campaign $campaign): void
    {
        $this->quietly(fn () => $this->tell($campaign->team_id, 'campaign', Str::limit("{$campaign->name} is finished", 150), 'Everyone on the list has been called.', campaign: $campaign));
    }

    public function weekly(int $teamId): void
    {
        $this->quietly(fn () => $this->tell($teamId, 'weekly', 'Your week in calls', 'Your weekly summary is ready.'));
    }

    /** Said once, by the call that takes the credit below the line. */
    public function creditSpent(int $teamId, int $cents): void
    {
        $this->quietly(function () use ($teamId, $cents) {
            $left = $this->credits->balanceCents($teamId);
            $line = (int) config('calling.mobile.low_credit_cents');
            if ($left < $line && $left + $cents >= $line) {
                $this->tell($teamId, 'credit', 'Call credit is running low', 'You have $'.number_format(max(0, $left) / 100, 2).' left. Add credit on the website to keep calling.');
            }
        });
    }

    /** @param  string|null  $push  what a locked screen may show, when the list says more than strangers should read */
    private function tell(int $teamId, string $type, string $title, string $body, ?string $push = null, ?Call $call = null, ?Campaign $campaign = null): void
    {
        $team = Team::query()->with('members')->find($teamId);
        foreach ($team->members ?? [] as $member) {
            if ($member->suspended_at || ! self::settingsOf($member)[self::SWITCH_OF[$type]]) {
                continue;
            }
            $notification = AppNotification::withoutGlobalScopes()->create([
                'team_id' => $teamId, 'user_id' => $member->id, 'type' => $type, 'title' => Str::limit($title, 150), 'body' => $body,
                'call_id' => $call?->id, 'campaign_id' => $campaign?->id,
            ]);
            SendPushJob::dispatch($notification->id, $push ?? $body, $call?->to_number)->afterCommit();
        }
    }

    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
