<?php

namespace App\Calling\Calls;

use App\Calling\Campaigns\CampaignScheduler;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Enums\ConsentStatus;
use App\Calling\Outbox\Outbox;
use App\Calling\Support\FailureLog;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\Suppression;
use Illuminate\Support\Facades\DB;

/**
 * Applies a final outcome to a call exactly once: updates the campaign
 * contact (completed, retry with backoff, or exhausted), honours opt-outs by
 * adding the number to the do-not-call list, and writes the billing event to
 * the outbox in the same transaction.
 */
class CallFinalizer
{
    public function finalize(Call $call, CallOutcome $outcome, bool $consumesAttempt = true): void
    {
        DB::transaction(function () use ($call, $outcome, $consumesAttempt) {
            $call = Call::withoutGlobalScopes()->lockForUpdate()->findOrFail($call->id);
            // A second event for an already-finalized call (e.g. Analyzed after Ended) refines the record only.
            $first = $call->outcome === null;

            $call->forceFill([
                'outcome' => $outcome->value,
                'status' => $outcome === CallOutcome::Failed ? CallStatus::Failed->value : CallStatus::Completed->value,
                'ended_at' => $call->ended_at ?? now(),
            ])->save();

            if ($outcome === CallOutcome::OptedOut) {
                $this->optOut($call);
            }

            if ($first && ! $call->is_test && $call->campaign_contact_id) {
                $this->updateCampaignContact($call, $outcome, $consumesAttempt);

                $campaign = Campaign::withoutGlobalScopes()->find($call->campaign_id);

                if ($campaign) {
                    app(CampaignScheduler::class)->completeIfDone($campaign);
                }
            }

            if ($first && $call->direction === 'inbound' && $call->callback_of_call_id && $outcome->isTerminalForContact()) {
                $this->closeFollowUpsAfterCallback($call, $outcome);
            }

            if ($first) {
                Outbox::publish('call.completed', ['call_id' => $call->id, 'outcome' => $outcome->value], $call->team_id);
            }
        });
    }

    /**
     * Someone we were waiting to hear from rang back and had their conversation, so the retries still queued for
     * them are not needed. A failure here only means the retries stay, so it never breaks recording the call.
     */
    private function closeFollowUpsAfterCallback(Call $call, CallOutcome $outcome): void
    {
        try {
            CampaignContact::withoutGlobalScopes()
                ->where('team_id', $call->team_id)->where('contact_id', $call->contact_id)->where('status', 'pending')
                ->update(['status' => 'completed', 'last_outcome' => $outcome->value, 'next_attempt_at' => null, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            FailureLog::record($e, 'Closing retries after a callback');
        }
    }

    private function updateCampaignContact(Call $call, CallOutcome $outcome, bool $consumesAttempt): void
    {
        $cc = CampaignContact::withoutGlobalScopes()->with('campaign')->find($call->campaign_contact_id);
        if (! $cc || in_array($cc->status, ['completed', 'exhausted', 'skipped'], true)) {
            return;
        }

        $attempts = $consumesAttempt ? $cc->attempts + 1 : $cc->attempts;
        $campaign = $cc->campaign;

        if ($outcome->isTerminalForContact()) {
            $cc->forceFill(['attempts' => $attempts, 'status' => 'completed', 'last_outcome' => $outcome->value, 'next_attempt_at' => null])->save();

            return;
        }

        if ($attempts >= $campaign->max_attempts && $consumesAttempt) {
            $cc->forceFill(['attempts' => $attempts, 'status' => 'exhausted', 'last_outcome' => $outcome->value, 'next_attempt_at' => null])->save();

            return;
        }

        // Retry with backoff: interval * multiplier^(attempts-1); a requested callback waits the base interval.
        $multiplier = max(1, (int) $campaign->retry_backoff_multiplier);
        $delay = $campaign->retry_interval_minutes * ($consumesAttempt ? $multiplier ** max(0, $attempts - 1) : 1);
        $cc->forceFill([
            'attempts' => $attempts, 'status' => 'pending', 'last_outcome' => $outcome->value,
            'next_attempt_at' => now()->addMinutes($consumesAttempt ? $delay : 1),
        ])->save();
    }

    private function optOut(Call $call): void
    {
        $contact = Contact::withoutGlobalScopes()->find($call->contact_id);
        if (! $contact) {
            // Someone not on any list rang in and asked not to be called.
            if ($call->direction === 'inbound' && str_starts_with($call->to_number, '+')) {
                Suppression::withoutGlobalScopes()->firstOrCreate(
                    ['team_id' => $call->team_id, 'phone_e164' => $call->to_number],
                    ['reason' => 'opted_out', 'source' => 'call'],
                );
            }

            return;
        }
        $contact->forceFill(['do_not_call' => true, 'consent_status' => ConsentStatus::Revoked->value, 'consent_at' => now()])->save();
        ConsentEvent::withoutGlobalScopes()->create([
            'team_id' => $call->team_id, 'contact_id' => $contact->id, 'status' => ConsentStatus::Revoked->value,
            'source' => 'call', 'evidence' => "Opted out during call #{$call->id}", 'recorded_at' => now(),
        ]);
        Suppression::withoutGlobalScopes()->firstOrCreate(
            ['team_id' => $call->team_id, 'phone_e164' => $contact->phone_e164],
            ['reason' => 'opted_out', 'source' => 'call'],
        );
    }
}
