<?php

namespace App\Calling\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Models\Appointment;
use App\Models\Contact;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Appointments as the phone app shows them. */
class AppointmentCards
{
    public function __construct(private readonly BookingCalendar $calendar) {}

    /** @return Builder<Appointment> */
    public function real(): Builder
    {
        return Appointment::query()->where('is_test', false)->with(['call:id,agent_id', 'call.agent:id,name']);
    }

    /**
     * @param  iterable<Appointment>  $appointments
     * @return list<array<string, mixed>>
     */
    public function cards(int $teamId, iterable $appointments): array
    {
        $appointments = Collection::make($appointments);
        $zone = $this->calendar->timezone($teamId);
        $contacts = Contact::query()->whereIn('phone_e164', $appointments->pluck('phone')->filter()->unique()->all())->get(['id', 'name', 'phone_e164'])->keyBy('phone_e164');
        $opens = $this->calendar->settings($teamId)['opens'];

        return $appointments->map(function (Appointment $a) use ($zone, $contacts, $opens) {
            $contact = $contacts->get($a->phone);
            $agent = $a->call?->agent;

            return [
                'id' => (string) $a->id,
                'number' => $a->id,
                'contactId' => $contact ? (string) $contact->id : null,
                'name' => $a->name ?: $contact?->name ?: $a->phone ?: 'Name not given',
                'phone' => $a->phone,
                'date' => $a->starts_at->copy()->setTimezone($zone)->toDateString(),
                'start' => $a->has_time ? $this->minutes($a->starts_at, $zone) : $opens,
                // False when only the day was agreed. "start" is then the opening time, and the status is "pending".
                'hasTime' => $a->has_time,
                'length' => $a->length_minutes,
                'service' => $a->purpose,
                'status' => $this->status($a),
                'agent' => $agent ? ['id' => (string) $agent->id, 'name' => $agent->name] : null,
                'request' => $this->asked($a) ? [
                    'date' => $a->requested_starts_at->copy()->setTimezone($zone)->toDateString(),
                    'start' => $this->minutes($a->requested_starts_at, $zone),
                ] : null,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function card(Appointment $appointment): array
    {
        return $this->cards($appointment->team_id, [$appointment->load(['call:id,agent_id', 'call.agent:id,name'])])[0];
    }

    public function asked(Appointment $a): bool
    {
        return $a->status === 'booked' && $a->requested_starts_at !== null;
    }

    private function status(Appointment $a): string
    {
        return match (true) {
            $a->status === 'done' => 'attended',
            $a->status !== 'booked' => $a->status, // missed, cancelled
            $a->requested_starts_at !== null => 'reschedule',
            ! $a->has_time => 'pending',
            default => 'confirmed',
        };
    }

    private function minutes(CarbonInterface $at, string $zone): int
    {
        $local = $at->copy()->setTimezone($zone);

        return $local->hour * 60 + $local->minute;
    }
}
