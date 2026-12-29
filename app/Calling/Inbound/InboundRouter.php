<?php

namespace App\Calling\Inbound;

use App\Calling\Numbers\AnsweringGuard;
use App\Calling\Support\PhoneRegions;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Contact;
use App\Models\PhoneNumber;
use Illuminate\Support\Facades\Cache;

/**
 * Decides who an incoming call is for. A workspace's own number belongs to that workspace. A shared number
 * belongs to nobody, so a caller is matched to the workspace that most recently called them from it:
 * a person ringing back is answered by the business that rang them, who is told who it is and what it was about.
 */
class InboundRouter
{
    public function __construct(private readonly AnsweringGuard $answering) {}

    public function route(string $to, string $from): ?InboundRoute
    {
        $number = PhoneNumber::withoutGlobalScopes()->where('e164', $to)->where('status', 'active')->first();
        if (! $number) {
            return null;
        }
        $caller = PhoneRegions::normalize($from, $number->country) ?? $from;

        if (! $number->shared) {
            return $this->answering->mayAnswer($number->team_id) ? $this->own($number, $caller) : null;
        }

        // Only the business that called most recently counts. If it has since deleted or unpublished its agent,
        // the caller is not handed to an older business: they get the same answer as a stranger.
        $earlier = $this->latestCallTo($number, $caller);
        if ($earlier?->agent && $earlier->agent->status === 'published' && $this->answering->mayAnswer($earlier->team_id)) {
            return new InboundRoute($earlier->team_id, $earlier->agent, $earlier->contact ?? $this->contact($earlier->team_id, $caller), $earlier, InboundRoute::RECENT_CALL);
        }

        // A stranger on a shared number: the number's own answering agent, if the platform set one, without any caller details.
        return $number->inbound_agent_id
            ? new InboundRoute($number->team_id, Agent::withoutGlobalScopes()->find($number->inbound_agent_id), null, null, InboundRoute::NUMBER_DEFAULT)
            : null;
    }

    /** Remembers the decision for the call's later events, so the call is recorded under the same workspace. */
    public function remember(string $providerCallId, InboundRoute $route): void
    {
        Cache::put(self::key($providerCallId), [
            'team_id' => $route->teamId, 'agent_id' => $route->agent?->id, 'contact_id' => $route->contact?->id, 'matched_by' => $route->matchedBy,
            'earlier_call_id' => $route->earlierCall?->id,
        ], now()->addMinutes(30));
    }

    /** @return array{team_id: int, agent_id: ?int, contact_id: ?int, matched_by: string, earlier_call_id?: ?int}|null */
    public function remembered(string $providerCallId): ?array
    {
        return Cache::get(self::key($providerCallId));
    }

    private static function key(string $providerCallId): string
    {
        return 'calling:inbound:route:'.$providerCallId;
    }

    private function own(PhoneNumber $number, string $caller): ?InboundRoute
    {
        $contact = $this->contact($number->team_id, $caller);
        $earlier = $this->latestCallTo($number, $caller, $number->team_id);
        $agent = $number->inbound_agent_id ? Agent::withoutGlobalScopes()->find($number->inbound_agent_id) : null;
        // Nobody was chosen to answer: someone ringing back still reaches the agent who called them.
        $agent ??= $earlier?->agent?->status === 'published' ? $earlier->agent : null;
        if (! $agent) {
            return null;
        }

        return new InboundRoute($number->team_id, $agent, $contact, $earlier, InboundRoute::OWN_NUMBER);
    }

    private function contact(int $teamId, string $caller): ?Contact
    {
        return Contact::withoutGlobalScopes()->where('team_id', $teamId)->where('phone_e164', $caller)->first();
    }

    /** The newest real call placed from this number to the caller inside the callback window. */
    private function latestCallTo(PhoneNumber $number, string $caller, ?int $teamId = null): ?Call
    {
        return Call::withoutGlobalScopes()
            ->with(['agent', 'contact'])
            ->where('direction', 'outbound')
            ->where('is_test', false)
            ->where('from_number', $number->e164)
            ->where('to_number', $caller)
            ->when($teamId, fn ($query) => $query->where('team_id', $teamId))
            ->where('created_at', '>=', now()->subDays((int) config('calling.inbound.callback_window_days', 14)))
            ->latest('id')
            ->first();
    }
}
