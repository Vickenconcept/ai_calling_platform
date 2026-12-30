<?php

namespace App\Jobs;

use App\Models\AppNotification;
use App\Models\MobileDevice;
use App\Models\Team;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** Sends one notification to every phone its person is signed in on, through Expo, which passes it to Google or Apple. */
class SendPushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public int $notificationId, public string $body, public ?string $phone = null)
    {
        $this->onQueue(config('calling.queues.notifications'));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(): void
    {
        $notification = AppNotification::withoutGlobalScopes()->find($this->notificationId);
        $devices = $notification
            ? MobileDevice::query()->where('user_id', $notification->user_id)->where('push_token', 'like', 'Expo%')
                ->whereRelation('session', 'expires_at', '>', now())->get()
            : collect();
        if ($devices->isEmpty()) {
            return;
        }

        $urgent = $notification->type === 'attention';
        $alert = array_filter([
            'title' => $notification->title,
            'subtitle' => Team::query()->whereKey($notification->team_id)->value('name'),
            'body' => $this->body,
            'sound' => 'default',
            'priority' => $urgent ? 'high' : 'default',
            'channelId' => $urgent ? 'urgent' : 'updates',
            'categoryId' => $urgent ? 'urgent' : null,
            'data' => [
                'kind' => 'alert',
                'workspaceId' => (string) $notification->team_id,
                'alertId' => (string) $notification->id,
                'callId' => $notification->call_id ? (string) $notification->call_id : null,
                'phone' => $this->phone,
            ],
        ]);

        $answer = Http::acceptJson()->timeout(15)->when(config('calling.mobile.expo_access_token'), fn ($http, $token) => $http->withToken($token))
            ->post(config('calling.mobile.push_url'), $devices->map(fn (MobileDevice $device) => ['to' => $device->push_token] + $alert)->values()->all())
            ->throw()->json('data');

        // The app was removed from that phone, so its address is forgotten.
        foreach ($devices->values() as $i => $device) {
            if (($answer[$i]['details']['error'] ?? null) === 'DeviceNotRegistered') {
                $device->update(['push_token' => null]);
            }
        }
    }
}
