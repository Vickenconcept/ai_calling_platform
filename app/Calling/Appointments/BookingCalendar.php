<?php

namespace App\Calling\Appointments;

use App\Models\Appointment;
use App\Models\CallingSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * When a workspace can be booked: its opening hours, breaks and what is already in the book. All times of day are
 * minutes after midnight on the workspace's own clock.
 */
class BookingCalendar
{
    public const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    private const STEP = 30;

    /** Used until the workspace says otherwise. */
    private const DEFAULTS = [
        'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
        'opens' => 540,
        'closes' => 1020,
        'lunch' => null,
        'services' => ['Appointment'],
        'lengths' => [30, 45, 60],
    ];

    /** @return array{days: list<string>, opens: int, closes: int, lunch: array{start: int, end: int}|null, services: list<string>, lengths: list<int>} */
    public function settings(int $teamId): array
    {
        return array_merge(self::DEFAULTS, (array) CallingSetting::forTeam($teamId)->refresh()->booking);
    }

    public function timezone(int $teamId): string
    {
        return CallingSetting::forTeam($teamId)->refresh()->localTimezone();
    }

    /**
     * Free start times on each day from one date to another, both included.
     *
     * @return list<array{date: string, open: bool, starts: list<int>}>
     */
    public function free(int $teamId, string $from, string $to, int $length, ?int $ignore = null): array
    {
        $zone = $this->timezone($teamId);
        $settings = $this->settings($teamId);
        [$day, $last] = [CarbonImmutable::createFromFormat('!Y-m-d', $from, $zone), CarbonImmutable::createFromFormat('!Y-m-d', $to, $zone)];
        $taken = $this->taken($teamId, $day, $last->addDay(), $ignore);
        $days = [];

        for (; $day->lte($last); $day = $day->addDay()) {
            $open = in_array(self::DAYS[$day->dayOfWeekIso - 1], $settings['days'], true);
            $starts = [];
            for ($start = $settings['opens']; $open && $start + $length <= $settings['closes']; $start += self::STEP) {
                $at = $this->at($day, $start);
                if ($at->isFuture() && ! $this->duringBreak($settings, $start, $length) && ! $this->clashes($taken, $at, $length)) {
                    $starts[] = $start;
                }
            }
            $days[] = ['date' => $day->toDateString(), 'open' => $open, 'starts' => $starts];
        }

        return $days;
    }

    /** Whether the workspace takes bookings then at all, whoever else is booked. */
    public function takesBookingsAt(int $teamId, CarbonImmutable $start, int $length): bool
    {
        $settings = $this->settings($teamId);
        $local = $start->setTimezone($this->timezone($teamId));
        $minute = $local->hour * 60 + $local->minute;

        return in_array(self::DAYS[$local->dayOfWeekIso - 1], $settings['days'], true)
            && $minute >= $settings['opens'] && $minute + $length <= $settings['closes']
            && ! $this->duringBreak($settings, $minute, $length);
    }

    public function isFree(int $teamId, CarbonImmutable $start, int $length, ?int $ignore = null): bool
    {
        return ! $this->clashes($this->taken($teamId, $start, $start->addMinutes($length), $ignore), $start, $length);
    }

    public function moment(int $teamId, string $date, int $minutes): CarbonImmutable
    {
        return $this->at(CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone($teamId)), $minutes)->utc();
    }

    /**
     * Looking and booking happen as one step, so two people cannot take the same time.
     *
     * @template T
     *
     * @param  Closure(): T  $book
     * @return T
     */
    public function alone(int $teamId, Closure $book): mixed
    {
        return Cache::lock("calling:booking:{$teamId}", 15)->block(8, $book);
    }

    /** By the clock on the wall, so it stays right on days the clocks change. */
    private function at(CarbonImmutable $day, int $minutes): CarbonImmutable
    {
        return $day->setTime(intdiv($minutes, 60), $minutes % 60);
    }

    /** @return list<array{0: int, 1: int}> start and end of everything booked, as timestamps */
    private function taken(int $teamId, CarbonImmutable $from, CarbonImmutable $to, ?int $ignore): array
    {
        return Appointment::withoutGlobalScopes()->where('team_id', $teamId)->where('is_test', false)->where('has_time', true)
            ->where('status', '!=', 'cancelled')->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->where('starts_at', '<', $to->utc())->where('starts_at', '>', $from->subDay()->utc())
            ->get(['id', 'starts_at', 'length_minutes', 'has_time'])
            ->map(fn (Appointment $a) => [$a->starts_at->getTimestamp(), $a->endsAt()->getTimestamp()])->all();
    }

    /** @param  list<array{0: int, 1: int}>  $taken */
    private function clashes(array $taken, CarbonImmutable $start, int $length): bool
    {
        [$begins, $ends] = [$start->getTimestamp(), $start->addMinutes($length)->getTimestamp()];
        foreach ($taken as [$from, $to]) {
            if ($begins < $to && $ends > $from) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $settings */
    private function duringBreak(array $settings, int $start, int $length): bool
    {
        return $settings['lunch'] && $start < $settings['lunch']['end'] && $start + $length > $settings['lunch']['start'];
    }
}
