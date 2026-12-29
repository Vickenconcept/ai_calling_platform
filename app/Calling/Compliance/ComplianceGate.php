<?php

namespace App\Calling\Compliance;

use App\Calling\Billing\Credits;
use App\Calling\Enums\ConsentStatus;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Support\PhoneRegions;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\Suppression;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Carbon;

/**
 * Runs before every campaign call; a call is placed only when this returns
 * allow(). Rules, in order: kill switches, campaign state, permanent blocks
 * (do-not-call, suppression list, revoked consent, bad number, country rules,
 * attempts used up), then deferrals (unknown time zone, outside calling hours,
 * no credit, daily limit). Test calls to the owner bypass campaign rules but
 * never the kill switches (see TestCallService).
 */
class ComplianceGate
{
    public function __construct(private readonly Credits $credits, private readonly NumberRouting $routing) {}

    public function check(Campaign $campaign, CampaignContact $cc, Contact $contact, ?CarbonInterface $now = null, ?int $ignoreCallId = null): GateDecision
    {
        $now = $now ? Carbon::instance($now) : now();
        $settings = CallingSetting::withoutGlobalScopes()->where('team_id', $campaign->team_id)->first();

        if (config('calling.kill_switch')) {
            return GateDecision::defer('global_kill_switch');
        }
        if ($settings?->kill_switch) {
            return GateDecision::defer('team_kill_switch');
        }
        if ($campaign->status !== 'running') {
            return GateDecision::defer('campaign_not_running');
        }
        if ($campaign->ends_at && $now->greaterThan($campaign->ends_at)) {
            return GateDecision::block('campaign_ended');
        }

        // --- permanent blocks ---
        if ($contact->do_not_call) {
            return GateDecision::block('do_not_call');
        }
        if (Suppression::withoutGlobalScopes()->where('team_id', $campaign->team_id)->where('phone_e164', $contact->phone_e164)->exists()) {
            return GateDecision::block('suppressed');
        }
        // No consent record is allowed (B2B cold calling rules differ by market), but a recorded refusal always stands.
        if ($contact->consent_status === ConsentStatus::Revoked->value) {
            return GateDecision::block('opted_out');
        }
        if (! PhoneRegions::isE164($contact->phone_e164)) {
            return GateDecision::block('invalid_number');
        }

        $country = strtoupper((string) ($contact->country ?: PhoneRegions::country($contact->phone_e164)));
        if ($settings && $country !== '') {
            if (in_array($country, array_map('strtoupper', (array) $settings->blocked_countries), true)) {
                return GateDecision::block('country_blocked');
            }
            $allowed = array_map('strtoupper', (array) $settings->allowed_countries);
            if ($allowed && ! in_array($country, $allowed, true)) {
                return GateDecision::block('country_not_allowed');
            }
        }
        if ($campaign->phoneNumber && ! $this->routing->canCall($campaign->phoneNumber->telephony_provider, $country)) {
            return GateDecision::block('number_cannot_reach_country');
        }
        if ($cc->attempts >= $campaign->max_attempts) {
            return GateDecision::block('max_attempts');
        }

        // --- temporary deferrals ---
        // Local hours only: a contact whose time zone is unknown waits rather than being called by a guess.
        if ($this->timezoneFor($contact) === null) {
            return GateDecision::defer('timezone_unknown');
        }
        if (! $this->withinCallingWindow($campaign, $contact, $now)) {
            return GateDecision::defer('outside_calling_hours');
        }
        if (! $this->credits->coversAnotherCall((int) $campaign->team_id, $ignoreCallId)) {
            return GateDecision::defer('insufficient_credits');
        }

        $startOfDay = $now->copy()->setTimezone($campaign->timezone ?: 'UTC')->startOfDay()->utc();
        $today = Call::withoutGlobalScopes()->countsAsCall()
            ->where('campaign_id', $campaign->id)->where('created_at', '>=', $startOfDay)
            ->when($ignoreCallId, fn ($q) => $q->whereKeyNot($ignoreCallId))->count();
        if ($today >= $campaign->daily_call_limit) {
            return GateDecision::defer('daily_limit_reached');
        }

        return GateDecision::allow();
    }

    public function timezoneFor(Contact $contact): ?string
    {
        $tz = $contact->timezone;
        if ($tz && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }

        return PhoneRegions::timezone((string) $contact->phone_e164);
    }

    /** Calling days and hours are judged in the contact's own time zone. */
    public function withinCallingWindow(Campaign $campaign, Contact $contact, CarbonInterface $now): bool
    {
        $tz = $this->timezoneFor($contact);
        if ($tz === null) {
            return false;
        }
        $local = Carbon::instance($now)->setTimezone($tz);

        $days = $campaign->calling_days ?: config('calling.defaults.calling_days');
        if (! in_array($local->dayOfWeekIso, array_map('intval', $days), true)) {
            return false;
        }

        $time = $local->format('H:i');

        return $time >= $campaign->calling_hours_start && $time < $campaign->calling_hours_end;
    }
}
