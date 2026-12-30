<?php

namespace App\Calling\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Calling\Insights\AskGuard;
use App\Calling\Insights\InsightChat;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\InsightMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The app's Command Center. Everyday questions are answered straight from the workspace's own records, at once and
 * free. Anything else goes to the assistant that has read the calls. It only ever reads.
 */
class PhoneAssistant
{
    public function __construct(
        private readonly CallCards $calls,
        private readonly AppointmentCards $appointments,
        private readonly CampaignForms $campaigns,
        private readonly BookingCalendar $calendar,
        private readonly Spending $spending,
        private readonly Figures $figures,
        private readonly InsightChat $chat,
    ) {}

    /** @return array<string, mixed> */
    public function answer(int $teamId, User $user, string $text): array
    {
        $about = Str::lower($text);
        $has = fn (string ...$words): bool => preg_match('/\b('.implode('|', $words).')/u', $about) === 1;

        // "Why" and "what do people think" are about what was said on calls, which only the reading assistant knows.
        $reply = $has('why', 'complain', 'how come', 'what are (people|customers|callers)', 'what do') ? null : match (true) {
            $has('call ?back', 'waiting', 'needs? (me|a person|someone)', 'ring back') => $this->waiting(),
            $has('missed', 'unanswered') => $this->missed(),
            $has('cancell?ed') && $has('appointment', 'booking', 'cancell?ed') => $this->cancelled($teamId),
            $has('free (time|slot)', 'availab', 'open (time|slot)', 'when can i book') => $this->freeTimes($teamId, $about),
            $has('appointment', 'booked', 'booking', 'schedule', 'diary') => $this->booked($teamId, $about),
            $has('campaign') => $this->running(),
            $has('credit', 'balance', 'money left', 'top up') => $this->credit($teamId),
            $has('do not call', 'do-not-call', 'dnc', 'blocked', 'opted out') => $this->blocked(),
            $has('today', 'summary', 'how are we doing', 'how did we do') => $this->today($teamId, $user),
            default => null,
        };
        $reply ??= $this->person($teamId, $text) ?? $this->read($teamId, $user, $text);

        return [
            // Each person has one conversation in each workspace.
            'conversationId' => "cnv_{$teamId}_{$user->id}",
            'message' => ['id' => 'msg_'.Str::ulid()] + $reply + ['calls' => [], 'link' => null],
        ];
    }

    /** @return array<string, mixed> */
    private function waiting(): array
    {
        $count = Call::query()->waitingForPerson()->count();

        return [
            'text' => $count ? ($count === 1 ? '1 caller is waiting for a person:' : "{$count} callers are waiting for a person:") : 'Nobody is waiting for a call back.',
            'calls' => $this->cards($this->calls->ready()->waitingForPerson()->orderByDesc('id')->limit(5)->get()),
            'link' => $this->link('Open calls', 'calls'),
        ];
    }

    /** @return array<string, mixed> */
    private function missed(): array
    {
        $missed = $this->calls->ready()->where('direction', 'inbound')->where('outcome', 'no_answer')->where('created_at', '>=', now()->subDays(7));
        $count = (clone $missed)->count();

        return [
            'text' => $count ? ($count === 1 ? '1 missed call in the last 7 days:' : "{$count} missed calls in the last 7 days:") : 'No missed calls in the last 7 days.',
            'calls' => $this->cards($missed->orderByDesc('id')->limit(5)->get()),
            'link' => $this->link('Open calls', 'calls'),
        ];
    }

    /** @return array<string, mixed> */
    private function booked(int $teamId, string $about): array
    {
        $now = $this->now($teamId);
        [$from, $to, $when] = match (true) {
            str_contains($about, 'tomorrow') => [$now->addDay()->startOfDay(), $now->addDays(2)->startOfDay(), 'tomorrow'],
            str_contains($about, 'today') => [$now->startOfDay(), $now->addDay()->startOfDay(), 'today'],
            str_contains($about, 'week') => [$now->startOfDay(), $now->addDays(7)->startOfDay(), 'in the next 7 days'],
            default => [$now->startOfDay(), null, 'coming up'],
        };
        $found = $this->appointments->real()->where('status', 'booked')->where('starts_at', '>=', $from->utc())->when($to, fn ($q) => $q->where('starts_at', '<', $to->utc()));
        $count = (clone $found)->count();

        return [
            'text' => $count
                ? $this->lines(($count === 1 ? '1 appointment' : "{$count} appointments")." {$when}:", $found->orderBy('starts_at')->limit(8)->get(), $teamId, $count)
                : "No appointments {$when}.",
            'link' => $this->link('Open appointments', 'appointments'),
        ];
    }

    /** @return array<string, mixed> */
    private function cancelled(int $teamId): array
    {
        $found = $this->appointments->real()->where('status', 'cancelled')->where('updated_at', '>=', now()->subDays(30));
        $count = (clone $found)->count();

        return [
            'text' => $count
                ? $this->lines(($count === 1 ? '1 appointment was' : "{$count} appointments were").' cancelled in the last 30 days:', $found->orderByDesc('starts_at')->limit(8)->get(), $teamId, $count)
                : 'No appointments were cancelled in the last 30 days.',
            'link' => $this->link('Open appointments', 'appointments'),
        ];
    }

    /** @return array<string, mixed> */
    private function freeTimes(int $teamId, string $about): array
    {
        $now = $this->now($teamId);
        $length = $this->calendar->settings($teamId)['lengths'][0] ?? 30;
        $day = match (true) {
            str_contains($about, 'tomorrow') => $now->addDay(),
            str_contains($about, 'today') => $now,
            default => null,
        };
        $days = $this->calendar->free($teamId, ($day ?? $now)->toDateString(), ($day ?? $now->addDays(7))->toDateString(), $length);
        $free = array_slice(array_values(array_filter($days, fn (array $d) => $d['starts'] !== [])), 0, $day ? 1 : 3);
        if (! $free) {
            return ['text' => $day ? ($days[0]['open'] ? 'No free times that day.' : 'You are closed that day.') : 'No free times in the next 7 days.', 'link' => $this->link('Open appointments', 'appointments')];
        }

        return [
            'text' => "Free times for {$length} minutes:\n".implode("\n", array_map(fn (array $d) => CarbonImmutable::parse($d['date'])->format('l j M').': '
                .implode(', ', array_map($this->clock(...), array_slice($d['starts'], 0, 8))).(count($d['starts']) > 8 ? ' and later' : ''), $free)),
            'link' => $this->link('Open appointments', 'appointments'),
        ];
    }

    /** @return array<string, mixed> */
    private function running(): array
    {
        $open = $this->campaigns->ready()->whereIn('status', ['running', 'paused'])->orderByRaw("case when status = 'running' then 0 else 1 end")->orderByDesc('id')->limit(6)->get();

        return [
            'text' => $open->isEmpty() ? 'No campaign is running.' : $open->map(fn (Campaign $c) => "{$c->name}: {$c->done} of {$c->total} done, {$c->booked} booked".($c->status === 'paused' ? ' (paused)' : ''))->implode("\n"),
            'link' => $this->link('Open campaigns', 'campaigns'),
        ];
    }

    /** @return array<string, mixed> */
    private function credit(int $teamId): array
    {
        $left = $this->spending->callsLeft($teamId);
        $trial = $this->spending->trial($teamId);
        $lines = array_filter([
            $trial ? 'Your free trial is running'.($trial['minutesLeft'] !== null ? ", with {$trial['minutesLeft']} minutes left." : '.') : null,
            'Your call credit is $'.number_format($this->spending->balance($teamId) / 100, 2).'.',
            $left !== null ? "That is enough for about {$left} calls." : null,
            $this->spending->isLow($teamId) ? 'It is running low. Add credit on the website.' : null,
        ]);

        return ['text' => implode("\n", $lines)];
    }

    /** @return array<string, mixed> */
    private function blocked(): array
    {
        $count = Contact::query()->blocked()->count();
        $names = Contact::query()->blocked()->orderByDesc('updated_at')->limit(5)->get(['id', 'name', 'phone_e164'])->map(fn (Contact $c) => $c->name ?: $c->phone_e164)->implode(', ');

        return [
            'text' => $count ? ($count === 1 ? '1 person is' : "{$count} people are")." on Do Not Call. Latest: {$names}." : 'Nobody is on Do Not Call.',
            'link' => $this->link('Open contacts', 'contacts'),
        ];
    }

    /** @return array<string, mixed> */
    private function today(int $teamId, User $user): array
    {
        $home = $this->figures->home($teamId, $user);
        $campaigns = count($home['activeCampaigns']);

        return ['text' => implode("\n", [
            "Calls today: {$home['today']['calls']}".($home['today']['calls'] ? ", {$home['today']['answeredRate']}% answered" : ''),
            "Waiting for a person: {$home['waitingCount']}",
            "Appointments coming up: {$home['upcomingAppointments']}",
            "Campaigns calling: {$campaigns}",
        ]), 'link' => $this->link('Open calls', 'calls')];
    }

    /** Someone named in the question. @return array<string, mixed>|null */
    private function person(int $teamId, string $text): ?array
    {
        preg_match_all('/\b\p{Lu}[\p{L}\'-]{2,}/u', $text, $words);
        $names = array_values(array_diff($words[0], ['Who', 'What', 'When', 'Where', 'Which', 'Did', 'Does', 'Has', 'Have', 'How', 'Find', 'Show', 'Tell', 'Look', 'Call', 'Can', 'The', 'Are', 'Was', 'Were', 'Any', 'Give', 'Please', 'Search', 'Mr', 'Mrs', 'Miss']));
        if (! $names) {
            return null;
        }
        $query = Contact::query();
        foreach (array_slice($names, 0, 3) as $name) {
            $query->where('name', 'like', Format::like($name));
        }
        $found = $query->orderByDesc('id')->limit(4)->get();
        if ($found->isEmpty()) {
            return null;
        }
        if ($found->count() > 1) {
            return ['text' => "I found more than one:\n".$found->map(fn (Contact $c) => "{$c->name}, {$c->phone_e164}")->implode("\n"), 'link' => $this->link('Open contacts', 'contacts')];
        }

        $contact = $found[0];
        $calls = $this->calls->ready()->where('contact_id', $contact->id)->orderByDesc('id')->limit(3)->get();
        $next = $this->appointments->real()->where('phone', $contact->phone_e164)->where('status', 'booked')->where('starts_at', '>=', now())->orderBy('starts_at')->first();

        return [
            'text' => implode("\n", array_filter([
                "{$contact->name}, {$contact->phone_e164}",
                $next ? 'Next appointment: '.$this->line($next, $teamId, false) : 'No appointment coming up.',
                $calls->isEmpty() ? 'No calls yet.' : 'Latest calls:',
            ])),
            'calls' => $this->cards($calls),
            'link' => $this->link('Open contacts', 'contacts'),
        ];
    }

    /** @return array<string, mixed> */
    private function read(int $teamId, User $user, string $text): array
    {
        if (! $this->chat->available($teamId)) {
            return ['text' => "I can tell you about callers waiting, missed calls, appointments, free times, campaigns, credit, Do Not Call and today's figures. You can also ask about a customer by name."];
        }
        try {
            AskGuard::run(fn () => $this->chat->ask($teamId, $user->id, $text, false));
        } catch (ValidationException $e) {
            throw MobileError::unavailable($e->getMessage());
        }
        $answer = InsightMessage::query()->where('user_id', $user->id)->where('role', 'assistant')->latest('id')->firstOrFail();

        return [
            // The app shows the calls as cards, so their numbers are not needed in the words.
            'text' => trim((string) preg_replace(['/ ?\[call \d+\]/', '/ +([.,;:])/'], ['', '$1'], $answer->content)),
            'calls' => $this->cards($this->calls->ready()->whereKey(array_slice($answer->citations ?? [], 0, 5))->orderByDesc('id')->get()),
        ];
    }

    /** @param  Collection<int, Appointment>  $appointments */
    private function lines(string $first, Collection $appointments, int $teamId, int $count): string
    {
        $more = $count - $appointments->count();

        return $first."\n".$appointments->map(fn (Appointment $a) => $this->line($a, $teamId))->implode("\n").($more > 0 ? "\nand {$more} more" : '');
    }

    private function line(Appointment $a, int $teamId, bool $named = true): string
    {
        $at = $a->starts_at->copy()->setTimezone($this->calendar->timezone($teamId));

        return $at->format($a->has_time ? 'D j M, g:i A' : 'D j M').($named ? ': '.($a->name ?: $a->phone) : '').", {$a->purpose}";
    }

    /** @param  Collection<int, Call>  $calls  @return list<array<string, mixed>> */
    private function cards(Collection $calls): array
    {
        return $calls->map(fn (Call $call) => array_intersect_key($this->calls->card($call), array_flip(['id', 'name', 'phone', 'detail', 'outcome', 'urgent', 'handled'])))->values()->all();
    }

    /** @return array{label: string, target: string} */
    private function link(string $label, string $target): array
    {
        return ['label' => $label, 'target' => $target];
    }

    private function clock(int $minutes): string
    {
        return CarbonImmutable::today()->setTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A');
    }

    private function now(int $teamId): CarbonImmutable
    {
        return CarbonImmutable::now($this->calendar->timezone($teamId));
    }
}
