<?php

namespace App\Calling\Campaigns;

use App\Calling\Calls\CallPlacer;
use App\Calling\Compliance\ComplianceGate;
use App\Calling\Enums\CallStatus;
use App\Calling\Numbers\CallingNumbers;
use App\Jobs\PlaceCallJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns pending campaign contacts into queued calls without ever fanning out
 * blindly. Slots = min(campaign concurrency, tenant concurrency, per-minute rate
 * budget, batch size). Every contact passes the ComplianceGate first.
 */
class CampaignScheduler
{
    public function __construct(
        private readonly ComplianceGate $gate,
        private readonly CallPlacer $placer,
        private readonly CallingNumbers $numbers,
    ) {}

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchDue(?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        $this->reapStaleCalls();

        Campaign::withoutGlobalScopes()
            ->where('status', 'running')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->with('agent')
            ->each(function (Campaign $campaign) use (&$stats, $now) {
                foreach ($this->dispatchForCampaign($campaign, $now) as $k => $v) {
                    $stats[$k] += $v;
                }
                $this->completeIfDone($campaign);
            });

        return $stats;
    }

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchForCampaign(Campaign $campaign, ?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        $available = $this->numbers->available($campaign->team_id);
        if (! $campaign->agent || $campaign->agent->status !== 'published' || $available->isEmpty()) {
            return $stats; // not ready: waits, nothing is dialed
        }
        $chosen = $campaign->phone_number_id;

        $slots = $this->slots($campaign, $now);
        if ($slots <= 0) {
            return $stats;
        }

        $due = CampaignContact::withoutGlobalScopes()->with('contact')
            ->where('campaign_id', $campaign->id)->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->orderBy('next_attempt_at')->orderBy('id')
            ->limit($slots * 3)->get();

        foreach ($due as $cc) {
            if ($slots <= 0) {
                break;
            }
            // The compliance check and the call both use the number picked for this person.
            $campaign->setRelation('phoneNumber', $this->numbers->forCall($campaign->team_id, $chosen, (string) $cc->contact?->phone_e164, $available));
            // A number carrying as many calls as it can leaves this person for the next round.
            if ($campaign->phoneNumber && ! $this->numbers->hasRoom($campaign->phoneNumber)) {
                $stats['deferred']++;

                continue;
            }
            $decision = $this->gate->check($campaign, $cc, $cc->contact, $now);

            if ($decision->blocked()) {
                $cc->forceFill(['status' => 'skipped', 'skip_reason' => $decision->reason])->save();
                $stats['blocked']++;

                continue;
            }
            if ($decision->deferred()) {
                $stats['deferred']++;

                continue;
            }

            $call = $this->createCall($campaign, $cc);
            $cc->forceFill(['status' => 'queued'])->save();
            PlaceCallJob::dispatch($call->id)->delay(now()->addSeconds($this->numbers->startDelay($campaign->phoneNumber)));
            $stats['queued']++;
            $slots--;
        }

        return $stats;
    }

    public function slots(Campaign $campaign, CarbonInterface $now): int
    {
        $settings = CallingSetting::withoutGlobalScopes()->where('team_id', $campaign->team_id)->first();
        $tenantMax = min((int) ($settings?->max_concurrent ?: PHP_INT_MAX), (int) config('calling.limits.tenant_max_concurrent'));
        $tenantRate = min((int) ($settings?->calls_per_minute ?: PHP_INT_MAX), (int) config('calling.limits.tenant_calls_per_minute'));

        $campaignInFlight = Call::withoutGlobalScopes()->active()->where('campaign_id', $campaign->id)->count();
        $tenantInFlight = Call::withoutGlobalScopes()->active()->where('team_id', $campaign->team_id)->count();
        $lastMinute = Call::withoutGlobalScopes()->countsAsCall()->where('team_id', $campaign->team_id)->where('created_at', '>', $now->copy()->subMinute());
        $campaignLastMinute = (clone $lastMinute)->where('campaign_id', $campaign->id)->count();
        $tenantLastMinute = $lastMinute->count();

        return max(0, min(
            $campaign->max_concurrent - $campaignInFlight,
            $tenantMax - $tenantInFlight,
            $campaign->calls_per_minute - $campaignLastMinute,
            $tenantRate - $tenantLastMinute,
            (int) config('calling.limits.scheduler_batch_size'),
        ));
    }

    private function createCall(Campaign $campaign, CampaignContact $cc): Call
    {
        return Call::withoutGlobalScopes()->create([
            'team_id' => $campaign->team_id,
            'campaign_id' => $campaign->id,
            'campaign_contact_id' => $cc->id,
            'contact_id' => $cc->contact_id,
            'agent_id' => $campaign->agent_id,
            'agent_version' => $campaign->agent->version,
            'idempotency_key' => 'camp-'.$campaign->id.'-cc-'.$cc->id.'-a'.($cc->attempts + 1).'-'.Str::random(6),
            'telephony_provider' => $campaign->phoneNumber->telephony_provider,
            'from_number' => $campaign->phoneNumber->e164,
            'to_number' => $cc->contact->phone_e164,
            'attempt_number' => $cc->attempts + 1,
            'status' => CallStatus::Queued->value,
            'scheduled_at' => now(),
        ]);
    }

    /** A lost webhook must not hold a concurrency slot forever. */
    public function reapStaleCalls(): int
    {
        $reaped = 0;

        // Read in small pieces: after an outage there can be a lot of them.
        foreach (Call::withoutGlobalScopes()->active()->where('updated_at', '<', now()->subMinutes(30))->lazyById(200) as $call) {
            $reaped++;
            $neverDialed = $call->status === CallStatus::Queued->value && ! $call->provider_call_id;
            if ($neverDialed) {
                $this->placer->markNeverDispatched($call, 'never_dispatched');

                continue;
            }
            $call->forceFill(['status' => 'failed', 'outcome' => 'failed', 'error' => 'no_provider_event', 'ended_at' => now()])->save();
            if ($call->campaign_contact_id && ! $call->is_test) {
                $cc = CampaignContact::withoutGlobalScopes()->with('campaign')->find($call->campaign_contact_id);
                if ($cc && in_array($cc->status, ['queued', 'calling'], true)) {
                    $attempts = $cc->attempts + 1;
                    $retry = $attempts < $cc->campaign->max_attempts;
                    $cc->forceFill([
                        'attempts' => $attempts, 'status' => $retry ? 'pending' : 'exhausted', 'last_outcome' => 'failed',
                        'next_attempt_at' => $retry ? now()->addMinutes($cc->campaign->retry_interval_minutes) : null,
                    ])->save();
                }
            }
        }

        return $reaped;
    }

    public function completeIfDone(Campaign $campaign): void
    {
        $open = CampaignContact::withoutGlobalScopes()->where('campaign_id', $campaign->id)->whereIn('status', ['pending', 'queued', 'calling'])->exists();
        if (! $open && $campaign->status === 'running' && $campaign->campaignContacts()->withoutGlobalScopes()->exists()) {
            $campaign->forceFill(['status' => 'completed'])->save();
        }
    }
}
