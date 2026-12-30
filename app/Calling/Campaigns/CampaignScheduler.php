<?php

namespace App\Calling\Campaigns;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Calls\CallEventProcessor;
use App\Calling\Calls\CallFinalizer;
use App\Calling\Calls\CallFollower;
use App\Calling\Calls\CallPlacer;
use App\Calling\Compliance\ComplianceGate;
use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\FailureLog;
use App\Calling\Tenancy\TenantContext;
use App\Jobs\PlaceCallJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns pending campaign contacts into queued calls without ever fanning out
 * blindly. Slots = min(campaign concurrency, tenant concurrency, per-minute rate
 * budget, batch size). Every contact passes the ComplianceGate first.
 */
class CampaignScheduler
{
    /** People looked at in one round, at least. */
    private const LOOK_AHEAD = 30;

    /** Reasons to wait that are about one person, not the whole campaign. */
    private const ABOUT_THE_PERSON = ['timezone_unknown', 'outside_calling_hours'];

    public function __construct(
        private readonly ComplianceGate $gate,
        private readonly CallPlacer $placer,
        private readonly CallingNumbers $numbers,
        private readonly TenantContext $tenant,
        private readonly ProviderRegistry $registry,
    ) {}

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchDue(?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        // Each part on its own: one that fails is logged and the others still run.
        $this->separately(fn () => $this->followOpenCalls());
        $this->separately(fn () => $this->reapStaleCalls());

        Campaign::withoutGlobalScopes()
            ->where('status', 'running')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            // A deleted workspace or a suspended customer calls nobody.
            ->whereIn('team_id', Team::query()->mayCall()->select('id'))
            ->with('agent')
            ->eachById(function (Campaign $campaign) use (&$stats, $now) {
                $this->separately(function () use ($campaign, &$stats, $now) {
                    $sent = $this->tenant->run($campaign->team_id, fn () => $this->dispatchForCampaign($campaign, $now));
                    foreach ($sent as $k => $v) {
                        $stats[$k] += $v;
                    }
                    $this->completeIfDone($campaign);
                });
            });

        return $stats;
    }

    private function separately(Closure $part): void
    {
        try {
            $part();
        } catch (Throwable $e) {
            FailureLog::record($e, 'Campaigns');
            report($e);
        }
    }

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchForCampaign(Campaign $campaign, ?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        $available = $this->numbers->lines($campaign->team_id);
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
            ->limit(max(self::LOOK_AHEAD, $slots * 3))->get();

        $busyUntil = $this->rungElsewhere($campaign, $due->pluck('contact.phone_e164')->filter()->all(), $now);

        foreach ($due as $cc) {
            if ($slots <= 0) {
                break;
            }
            // Another campaign is on the phone with them, or just was. They keep their place.
            if ($free = $busyUntil[(string) $cc->contact?->phone_e164] ?? null) {
                $cc->forceFill(['next_attempt_at' => $free])->save();
                $stats['deferred']++;

                continue;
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
                if (! in_array($decision->reason, self::ABOUT_THE_PERSON, true)) {
                    break; // Paused, out of credit, daily limit reached: the same for everyone in the list.
                }
                // Steps aside so the people behind can be called, and is looked at again shortly.
                $cc->forceFill(['next_attempt_at' => $now->copy()->addMinutes(5)])->save();

                continue;
            }

            $call = DB::transaction(function () use ($campaign, $cc) {
                // Taken only if nobody else took them first.
                $mine = CampaignContact::withoutGlobalScopes()->whereKey($cc->id)->where('status', 'pending')->update(['status' => 'queued']);

                return $mine ? $this->createCall($campaign, $cc) : null;
            });
            if (! $call) {
                continue;
            }
            PlaceCallJob::dispatch($call->id)->delay(now()->addSeconds($this->numbers->startDelay($campaign->phoneNumber)));
            $stats['queued']++;
            $slots--;
        }

        return $stats;
    }

    /**
     * People this workspace is ringing now, or whom another of its campaigns has just called, and when they may
     * be called again. Two calls at once only reach a busy line, and one straight after another annoys people.
     *
     * @param  list<string>  $phones
     * @return array<string, CarbonInterface>
     */
    private function rungElsewhere(Campaign $campaign, array $phones, CarbonInterface $now): array
    {
        $gap = (int) config('calling.limits.same_person_gap_minutes');
        $since = $now->copy()->subMinutes($gap);
        $calls = Call::withoutGlobalScopes()->where('team_id', $campaign->team_id)->whereIn('to_number', $phones)
            ->where(fn ($q) => $q->active()->orWhere(fn ($just) => $just->countsAsCall()->where('campaign_id', '!=', $campaign->id)
                ->where(fn ($time) => $time->where('ended_at', '>', $since)->orWhere('created_at', '>', $since))))
            ->get(['to_number', 'status', 'ended_at', 'created_at']);

        $until = [];
        foreach ($calls as $call) {
            $free = in_array($call->status, CallStatus::active(), true) ? $now->copy()->addMinutes(5) : ($call->ended_at ?? $call->created_at)->copy()->addMinutes($gap);
            if ($free->greaterThan($now) && (! isset($until[$call->to_number]) || $free->greaterThan($until[$call->to_number]))) {
                $until[$call->to_number] = $free;
            }
        }

        return $until;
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

    /**
     * A call should not read "In progress" after it has ended just because its report never arrived. Any call
     * still open two minutes after it was placed is asked about, each time the background work runs.
     */
    public function followOpenCalls(): void
    {
        $open = Call::withoutGlobalScopes()->whereNotNull('provider_call_id')->whereNull('outcome')
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(2)])
            ->where(fn ($q) => $q->active()->orWhere('status', CallStatus::Completed->value))
            ->oldest('updated_at')->limit(100)->get();

        foreach ($open as $call) {
            $this->separately(fn () => app(CallFollower::class)->follow($call));
        }
    }

    /** A lost webhook must not hold a concurrency slot forever. */
    public function reapStaleCalls(): int
    {
        $reaped = 0;

        // Read in small pieces: after an outage there can be a lot of them.
        $stale = Call::withoutGlobalScopes()->where('updated_at', '<', now()->subMinutes(30))
            // Over, but the report that says how it went never came.
            ->where(fn ($q) => $q->active()->orWhere(fn ($over) => $over->where('status', CallStatus::Completed->value)->whereNull('outcome')->where('created_at', '>', now()->subDays(2))));

        foreach ($stale->lazyById(200) as $call) {
            $recovered = $call->provider_call_id ? $this->recover($call) : false;
            // The voice service cannot be asked now. Closing the call would lose its bill, so it waits a few hours for an answer.
            if ($recovered === null && $call->updated_at->greaterThan(now()->subHours(6))) {
                continue;
            }
            $reaped++;
            if ($recovered) {
                continue;
            }
            if ($call->status === CallStatus::Completed->value) {
                app(CallFinalizer::class)->finalize($call, $call->duration_seconds ? CallOutcome::NotInterested : CallOutcome::NoAnswer);

                continue;
            }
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

    /** Asks the voice service how a call ended when its report was lost, so it is recorded and billed like any other. Null when it could not be asked. */
    private function recover(Call $call): ?bool
    {
        try {
            return $this->tenant->run($call->team_id, function () use ($call) {
                $state = $this->registry->voiceAgentFor($call->team_id, $call->voice_provider)->getCall($call->provider_call_id);
                if (! in_array($state->status, [CallStatus::Completed, CallStatus::Failed], true)) {
                    return false;
                }
                app(CallEventProcessor::class)->process(new ParsedEvent('recovered:'.$call->provider_call_id, CallEventType::Analyzed, $call->provider_call_id, [], $state));

                return $call->refresh()->outcome !== null;
            });
        } catch (Throwable $e) {
            FailureLog::record($e, 'Calls');

            return $e instanceof ProviderException && $e->retryable ? null : false;
        }
    }

    public function completeIfDone(Campaign $campaign): void
    {
        $open = CampaignContact::withoutGlobalScopes()->where('campaign_id', $campaign->id)->whereIn('status', ['pending', 'queued', 'calling'])->exists();
        if (! $open && $campaign->status === 'running' && $campaign->campaignContacts()->withoutGlobalScopes()->exists()) {
            $campaign->forceFill(['status' => 'completed'])->save();
            app(AppAlerts::class)->campaignFinished($campaign);
        }
    }
}
