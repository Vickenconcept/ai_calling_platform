<?php

namespace App\Calling\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Models\Agent;
use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\UsageEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** The numbers on the app's Home and Analytics screens. Days and hours are the workspace's own. */
class Figures
{
    /** An answered call that ended in one of these went well for the business. */
    private const WENT_WELL = ['interested', 'appointment_booked', 'callback_requested'];

    public function __construct(
        private readonly CallCards $calls,
        private readonly AppointmentCards $appointments,
        private readonly CampaignForms $campaigns,
        private readonly BookingCalendar $calendar,
        private readonly Spending $spending,
    ) {}

    /** @return array<string, mixed> */
    public function home(int $teamId, User $user): array
    {
        $now = CarbonImmutable::now($this->calendar->timezone($teamId));
        $today = $this->count($now->startOfDay(), $now->addSecond()); // with a call that ended just now
        $yesterday = $this->count($now->subDay()->startOfDay(), $now->startOfDay());
        $firstHour = min([intdiv($this->calendar->settings($teamId)['opens'], 60), $now->hour, ...array_keys($today['byHour'])]);
        $coming = Appointment::query()->where('is_test', false)->where('status', 'booked');
        // Read from a day back, as one that has started may not be over.
        $next = $this->appointments->real()->where('status', 'booked')->where('starts_at', '>', $now->subDay()->utc())->orderBy('starts_at')->orderBy('id')
            ->limit(60)->get()->filter(fn (Appointment $a) => $a->endsAt()->isFuture())->take(3);

        return [
            'generatedAt' => Format::moment($now),
            'routing' => 'ai',
            'today' => [
                'calls' => $today['calls'],
                'answeredRate' => (int) round($this->rate($today)),
                // Nothing to compare with when there were no calls yesterday, or none yet today.
                'answeredRateChange' => $today['calls'] && $yesterday['calls'] ? (int) round($this->rate($today) - $this->rate($yesterday)) : 0,
                'byHour' => array_map(fn (int $hour) => ['hour' => $hour, 'calls' => $today['byHour'][$hour] ?? 0], range($firstHour, $now->hour)),
            ],
            'upcomingAppointments' => (clone $coming)->where('starts_at', '>=', $now->utc())->count(),
            'credit' => Format::money($this->spending->balance($teamId)),
            'creditIsLow' => $this->spending->isLow($teamId),
            'trial' => $this->spending->trial($teamId),
            'waitingCount' => Call::query()->waitingForPerson()->count(),
            'waiting' => $this->calls->ready()->waitingForPerson()->orderByDesc('id')->limit(10)->get()->map($this->calls->waiting(...))->all(),
            'nextAppointments' => array_map(fn (array $card) => array_intersect_key($card, array_flip(['id', 'name', 'date', 'start', 'length', 'service', 'status'])), $this->appointments->cards($teamId, $next)),
            'activeCampaigns' => $this->campaigns->ready()->where('status', 'running')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Campaign $c) => ['id' => (string) $c->id, 'name' => $c->name, 'done' => (int) $c->done, 'total' => (int) $c->total])->all(),
            'unreadNotifications' => AppNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function period(int $teamId, string $period): array
    {
        $now = CarbonImmutable::now($this->calendar->timezone($teamId));
        // Each period against the one before it. This month is compared with the same days of last month.
        [$from, $to, $before, $beforeTo] = match ($period) {
            'week' => [$now->subDays(6)->startOfDay(), $now->addSecond(), $now->subDays(13)->startOfDay(), $now->subDays(6)->startOfDay()],
            'last-month' => [$now->startOfMonth()->subMonth(), $now->startOfMonth(), $now->startOfMonth()->subMonths(2), $now->startOfMonth()->subMonth()],
            default => [$now->startOfMonth(), $now->addSecond(), $now->startOfMonth()->subMonth(), $now->subMonthNoOverflow()],
        };
        $figures = $this->count($from, $to);
        $earlier = $this->count($before, $beforeTo);
        $spent = -(int) UsageEntry::query()->where('type', 'call_minutes')->where('created_at', '>=', $from->utc())->where('created_at', '<', $to->utc())->sum('amount_cents');
        $names = Agent::query()->whereIn('id', array_keys($figures['agents']))->pluck('name', 'id');
        $agents = [];
        foreach ($figures['agents'] as $id => $agent) {
            $agents[] = ['id' => (string) $id, 'name' => $names[$id] ?? 'Removed agent', 'successRate' => $agent['answered'] ? (int) round($agent['well'] * 100 / $agent['answered']) : 0, 'calls' => $agent['calls']];
        }
        usort($agents, fn (array $a, array $b) => [$b['successRate'], $b['calls']] <=> [$a['successRate'], $a['calls']]);

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => ($period === 'last-month' ? $to->subDay() : $now)->toDateString(),
            'calls' => $figures['calls'],
            'answerRate' => round($this->rate($figures), 1),
            'answerRateChange' => $figures['calls'] && $earlier['calls'] ? round($this->rate($figures) - $this->rate($earlier), 1) : 0,
            'booked' => $figures['kinds']['booked'],
            'talkSeconds' => $figures['seconds'],
            'outcomes' => Format::percentages($figures['kinds']),
            'answeredByHour' => array_map(fn (int $hour) => ['hour' => $hour, 'calls' => $figures['answeredByHour'][$hour] ?? 0], range(8, 18)),
            'spent' => Format::money($spent),
            'costPerCall' => Format::money($figures['calls'] ? (int) round($spent / $figures['calls']) : 0),
            // Nobody has told us what a booking is worth, and a made-up figure would mislead.
            'estimatedRevenue' => null,
            'agents' => $agents,
        ];
    }

    /** @return array{calls: int, answered: int, seconds: int, byHour: array<int, int>, answeredByHour: array<int, int>, kinds: array<string, int>, agents: array<int, array<string, int>>} */
    private function count(CarbonInterface $from, CarbonInterface $to): array
    {
        $figures = ['calls' => 0, 'answered' => 0, 'seconds' => 0, 'byHour' => [], 'answeredByHour' => [], 'kinds' => ['booked' => 0, 'followup' => 0, 'human' => 0, 'unanswered' => 0], 'agents' => []];
        $calls = $this->calls->finished()->where('created_at', '>=', $from->copy()->utc())->where('created_at', '<', $to->copy()->utc())
            ->select(['id', 'agent_id', 'status', 'outcome', 'urgent', 'duration_seconds', 'created_at']);

        // Read one by one: hours are the workspace's own, which databases do not all know how to work out.
        foreach ($calls->lazyById(2000) as $call) {
            $hour = $call->created_at->copy()->setTimezone($from->getTimezone())->hour;
            $answered = ! $this->calls->unanswered($call);
            $figures['calls']++;
            $figures['byHour'][$hour] = ($figures['byHour'][$hour] ?? 0) + 1;
            $kind = ['attention' => 'human', 'booked' => 'booked', 'missed' => 'unanswered', 'completed' => 'followup'][$this->calls->outcome($call)];
            $figures['kinds'][$kind]++;
            if ($answered) {
                $figures['answered']++;
                $figures['seconds'] += (int) $call->duration_seconds;
                $figures['answeredByHour'][$hour] = ($figures['answeredByHour'][$hour] ?? 0) + 1;
            }
            if ($call->agent_id) {
                $agent = $figures['agents'][$call->agent_id] ?? ['calls' => 0, 'answered' => 0, 'well' => 0];
                $figures['agents'][$call->agent_id] = [
                    'calls' => $agent['calls'] + 1, 'answered' => $agent['answered'] + (int) $answered,
                    'well' => $agent['well'] + (int) in_array($call->outcome, self::WENT_WELL, true),
                ];
            }
        }

        return $figures;
    }

    /** @param  array<string, mixed>  $figures */
    private function rate(array $figures): float
    {
        return $figures['calls'] ? $figures['answered'] * 100 / $figures['calls'] : 0.0;
    }
}
