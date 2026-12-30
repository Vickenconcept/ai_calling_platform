<?php

namespace App\Calling\Mobile;

use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Support\PhoneRegions;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Finished calls as the phone app shows them. */
class CallCards
{
    /** Nobody spoke on these. */
    public const UNANSWERED = ['no_answer', 'voicemail', 'failed'];

    /** What the cards read, so a list asks the database once. */
    private const WITH = ['contact:id,name', 'campaign:id,name', 'callbackOf:id,campaign_id', 'callbackOf.campaign:id,name', 'campaignContact:id,status,attempts,next_attempt_at'];

    /** @return Builder<Call> real calls that are over */
    public function finished(): Builder
    {
        return Call::query()->where('is_test', false)->whereNotIn('status', [...CallStatus::active(), CallStatus::Cancelled->value]);
    }

    /** @return Builder<Call> */
    public function ready(): Builder
    {
        return $this->finished()->with(self::WITH);
    }

    /** @return array<string, mixed> */
    public function card(Call $call): array
    {
        $campaign = $call->campaign ?? $call->callbackOf?->campaign;

        return [
            'id' => (string) $call->id,
            'contactId' => $call->contact_id ? (string) $call->contact_id : null,
            'name' => $call->contact?->name ?: $call->to_number,
            'phone' => $call->to_number,
            'photoUrl' => null,
            'direction' => $call->direction === 'inbound' ? 'in' : 'out',
            'startedAt' => Format::moment($call->started_at ?? $call->created_at),
            'length' => $this->unanswered($call) ? 0 : (int) $call->duration_seconds,
            'outcome' => $this->outcome($call),
            'detail' => $this->detail($call),
            'urgent' => (bool) $call->urgent,
            'handled' => $call->handled_at !== null,
            'campaign' => $campaign ? ['id' => (string) $campaign->id, 'name' => $campaign->name] : null,
            // The AI takes every call today.
            'answeredBy' => null,
        ];
    }

    /** @return array<string, mixed> */
    public function full(Call $call): array
    {
        $times = $call->turn_times;

        return $this->card($call) + [
            'summary' => $call->summary ?: null,
            'transcript' => $this->transcript($call),
            // False when the voice service gave no times, so "at" is worked out from how long each line is.
            'transcriptTimed' => is_array($times),
            'hasRecording' => filled($call->recording_url),
        ];
    }

    /** @return array<string, mixed> the few things a person waiting for an answer is shown by */
    public function waiting(Call $call): array
    {
        return array_intersect_key($this->card($call), array_flip(['id', 'name', 'phone', 'startedAt', 'detail', 'urgent']));
    }

    public function outcome(Call $call): string
    {
        return match (true) {
            $call->needsPerson() => 'attention',
            $call->outcome === CallOutcome::AppointmentBooked->value => 'booked',
            $this->unanswered($call) => 'missed',
            default => 'completed',
        };
    }

    public function unanswered(Call $call): bool
    {
        return in_array($call->outcome, self::UNANSWERED, true) || ($call->outcome === null && $call->status === CallStatus::Failed->value);
    }

    private function detail(Call $call): string
    {
        if ($call->summary && ! $this->unanswered($call)) {
            return Str::limit((string) preg_split('/(?<=[.!?])\s+/', trim($call->summary))[0], 59, '…');
        }
        $label = CallOutcome::tryFrom((string) $call->outcome)?->label() ?? 'Call ended';
        $next = $call->campaignContact;
        if ($this->unanswered($call) && $next?->status === 'pending' && $next->attempts === $call->attempt_number && $next->next_attempt_at?->isFuture()) {
            $zone = PhoneRegions::timezone($call->to_number) ?? CallingSetting::forTeam($call->team_id)->localTimezone();

            return 'No answer, will try again after '.$next->next_attempt_at->copy()->setTimezone($zone)->format('j M, g:i A');
        }

        return $label;
    }

    /** @return list<array{from: string, at: int, text: string}> */
    private function transcript(Call $call): array
    {
        preg_match_all('/^(Agent|User): (.*?)(?=\n(?:Agent|User): |\z)/ms', (string) $call->transcript, $lines, PREG_SET_ORDER);
        $times = is_array($call->turn_times) && count($call->turn_times) === count($lines) ? $call->turn_times : null;
        $letters = max(1, array_sum(array_map(fn (array $line) => mb_strlen($line[2]), $lines)));
        $before = 0;

        return array_map(function (array $line, int $i) use ($times, $letters, &$before, $call) {
            $at = $times ? $times[$i] : $before / $letters * (int) $call->duration_seconds;
            $before += mb_strlen($line[2]);

            return ['from' => $line[1] === 'Agent' ? 'ai' : 'caller', 'at' => (int) floor($at), 'text' => trim($line[2])];
        }, $lines, array_keys($lines));
    }

    /**
     * Finds calls by the person's name, the summary, or three or more digits of the number.
     *
     * @param  Builder<Call>  $query
     */
    public function search(Builder $query, string $search): void
    {
        $like = Format::like($search);
        $digits = Format::digits($search);
        $query->where(fn (Builder $any) => $any->where('summary', 'like', $like)
            ->orWhereIn('contact_id', Contact::query()->where('name', 'like', $like)->select('id'))
            ->when($digits, fn (Builder $q) => $q->orWhere('to_number', 'like', "%{$digits}%")));
    }
}
