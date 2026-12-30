<?php

namespace App\Calling\Appointments;

use App\Models\Appointment;
use App\Models\Call;
use App\Models\CallingSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/** Writes down what a call agreed about an appointment: a new one, a move or a cancellation. */
class AppointmentBook
{
    public function __construct(private readonly BookingCalendar $calendar) {}

    /** The clock the workspace lives by. */
    public function timezone(int $teamId): string
    {
        $country = CallingSetting::forTeam($teamId)->refresh()->country;

        return (string) config("countries.{$country}.tz", config('app.timezone'));
    }

    /** @param  array<string, mixed>  $found  what the analyst read: change, date, time, purpose, name */
    public function record(Call $call, array $found): void
    {
        $change = $found['change'] ?? 'none';
        if (! in_array($change, ['booked', 'moved', 'cancelled'], true)) {
            return;
        }

        // On every call, incoming ones too, to_number is the person and from_number is our line.
        $phone = $call->to_number;
        $start = $change === 'cancelled' ? null : $this->start($call, (string) ($found['date'] ?? ''), (string) ($found['time'] ?? ''));
        // A move without a clear new day keeps the old one, for a person to sort out.
        if ($change !== 'cancelled' && ! $start) {
            return;
        }

        if ($change !== 'booked' && $phone) {
            $earlier = Appointment::withoutGlobalScopes()->where('team_id', $call->team_id)->where('phone', $phone)->where('is_test', $call->is_test)
                ->where('status', 'booked')->where('starts_at', '>=', $call->created_at->copy()->startOfDay());
            // The day asked for is taken by someone else: the old one stands until a person decides.
            if ($start && $start[1] && ($kept = (clone $earlier)->orderBy('starts_at')->first())
                && ! $this->calendar->isFree($call->team_id, $start[0], $kept->length_minutes, $kept->id)) {
                $kept->update(['requested_starts_at' => $start[0]]);

                return;
            }
            $earlier->update(['status' => 'cancelled']);
        }
        if (! $start) {
            return;
        }

        $contact = $call->contact_id ? $call->contact()->withoutGlobalScopes()->first() : null;

        Appointment::withoutGlobalScopes()->firstOrCreate(['call_id' => $call->id], [
            'team_id' => $call->team_id,
            'name' => Str::limit(trim((string) ($contact?->name ?: ($found['name'] ?? ''))), 117) ?: null,
            'phone' => $phone,
            'purpose' => Str::limit(trim((string) ($found['purpose'] ?? '')), 157) ?: 'Appointment',
            'starts_at' => $start[0],
            'has_time' => $start[1],
            'is_test' => (bool) $call->is_test,
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: bool}|null the moment in UTC, and whether a time was said */
    private function start(Call $call, string $date, string $time): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $zone = $this->timezone($call->team_id);
        $hasTime = (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);

        try {
            $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.($hasTime ? $time : '00:00'), $zone);
        } catch (Throwable) {
            return null;
        }
        $called = CarbonImmutable::parse($call->created_at)->setTimezone($zone)->startOfDay();

        // A day that does not exist, has passed, or is over a year off was misread.
        if ($local->format('Y-m-d') !== $date || $local->lt($called) || $local->gt($called->addYear())) {
            return null;
        }

        return [$local->utc(), $hasTime];
    }
}
