<?php

namespace App\Calling\Calls;

use App\Models\Call;

/**
 * What the agent should remember about earlier real conversations with one person, as a few plain lines the
 * prompt can use, so a callback or a retry carries on from where the last call left off.
 */
class ConversationMemory
{
    private const LIMIT = 3;

    public static function about(int $teamId, ?int $contactId, ?int $exceptCallId = null): string
    {
        if (! $contactId) {
            return '';
        }

        $calls = Call::withoutGlobalScopes()
            ->where('team_id', $teamId)->where('contact_id', $contactId)->where('is_test', false)
            ->whereNotNull('outcome')->where('outcome', '!=', 'failed')
            ->when($exceptCallId, fn ($q) => $q->where('id', '!=', $exceptCallId))
            ->latest('id')->limit(self::LIMIT)->get(['started_at', 'created_at', 'direction', 'outcome', 'summary']);

        if ($calls->isEmpty()) {
            return '';
        }

        $lines = $calls->reverse()->map(function (Call $call): string {
            $when = ($call->started_at ?? $call->created_at)->diffForHumans();
            $who = $call->direction === 'inbound' ? 'They called us' : 'We called them';
            $result = str_replace('_', ' ', (string) $call->outcome);
            $about = $call->summary ? ': '.mb_substr(trim($call->summary), 0, 350) : '';

            return "{$who} {$when} (result: {$result}){$about}";
        })->implode(' | ');

        return "You have spoken with this person before, so carry on from there and never repeat what they already told you. If they asked to be called back, say you are calling as promised. Earlier calls, oldest first: {$lines}.";
    }
}
