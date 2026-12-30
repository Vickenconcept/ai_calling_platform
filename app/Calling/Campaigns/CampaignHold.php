<?php

namespace App\Calling\Campaigns;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Support\BackgroundWork;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;

/** Why a running campaign is calling nobody right now, in words its owner can act on. Null when nothing holds it. */
class CampaignHold
{
    public function __construct(private readonly Credits $credits, private readonly CallingNumbers $numbers, private readonly CampaignScheduler $scheduler) {}

    /** @return array{text: string, link: string|null, action: string|null}|null link is a page inside the workspace */
    public function for(Campaign $campaign): ?array
    {
        if ($campaign->status !== 'running' || ! $campaign->campaignContacts()->where('status', 'pending')->exists()) {
            return null;
        }
        $why = fn (string $text, ?string $link = null, ?string $action = null) => ['text' => $text, 'link' => $link, 'action' => $action];

        if (! $campaign->agent || $campaign->agent->status !== 'published') {
            return $why('The agent of this campaign is not live. Put it live and calling goes on by itself.', '/calling/agents', 'Open agents');
        }
        if (config('calling.kill_switch')) {
            return $why('Calling is paused on the platform for a moment. It goes on by itself.');
        }
        if (CallingSetting::forTeam($campaign->team_id)->kill_switch) {
            return $why('Calls are switched off for your workspace.', '/calling/integrations', 'Open settings');
        }
        if ($this->numbers->lines($campaign->team_id)->isEmpty()) {
            return $why('There is no line to call from right now. Calling goes on as soon as there is one.', '/calling/numbers', 'See phone numbers');
        }
        if (! $this->credits->coversAnotherCall($campaign->team_id) && ! Call::query()->active()->where('is_test', false)->exists()) {
            $next = app(Plans::class)->howToGoOn($campaign->team_id);

            return $why("Your credit is used up. {$next} and calling goes on by itself.", '/calling/billing', $next);
        }
        if ($campaign->starts_at?->isFuture()) {
            return $why('It has not reached its start date yet.');
        }

        $local = now()->setTimezone($campaign->timezone ?: 'UTC');
        $today = Call::query()->countsAsCall()->where('campaign_id', $campaign->id)->where('created_at', '>=', $local->startOfDay()->utc())->count();
        if ($today >= $campaign->daily_call_limit) {
            return $why('Today\'s limit of '.$campaign->daily_call_limit.' calls is reached. It goes on tomorrow.');
        }

        $days = array_map('intval', $campaign->calling_days ?: config('calling.defaults.calling_days'));
        $time = $local->format('H:i');
        if (! in_array($local->dayOfWeekIso, $days, true) || $time < substr((string) $campaign->calling_hours_start, 0, 5) || $time >= substr((string) $campaign->calling_hours_end, 0, 5)) {
            return $why('It is outside your calling hours. Calls go out from '.substr((string) $campaign->calling_hours_start, 0, 5).' to '.substr((string) $campaign->calling_hours_end, 0, 5).' in each person\'s own time.');
        }
        if (! BackgroundWork::running()) {
            return $why('Calls are held up on our side, not by anything you did. They go out by themselves as soon as it is fixed.');
        }
        $ownCalls = $campaign->campaignContacts()->whereIn('status', ['queued', 'calling'])->exists();
        if (! $ownCalls && ($this->scheduler->slots($campaign, now()) <= 0 || ! $this->numbers->lines($campaign->team_id)->contains(fn ($number) => $this->numbers->hasRoom($number)))) {
            return $why('Other calls are using the line. These people are called as soon as one ends.', '/calling/live', 'See calls');
        }

        return null;
    }
}
