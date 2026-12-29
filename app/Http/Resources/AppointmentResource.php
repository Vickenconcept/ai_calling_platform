<?php

namespace App\Http\Resources;

use App\Calling\Appointments\AppointmentBook;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A visit or meeting that a call arranged.
 *
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Read once for the whole list, not once per appointment.
        $key = "timezone:{$this->team_id}";
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, app(AppointmentBook::class)->timezone($this->team_id));
        }
        $zone = $request->attributes->get($key);
        $local = $this->starts_at->copy()->setTimezone($zone);

        return [
            'id' => $this->id,
            'call_id' => $this->call_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'purpose' => $this->purpose,
            /** One of booked, done or cancelled. */
            'status' => $this->status,
            /** The day, in the workspace's time zone (YYYY-MM-DD). */
            'date' => $local->toDateString(),
            /** The time of day in the workspace's time zone (HH:MM), or null when only the day was agreed. */
            'time' => $this->has_time ? $local->format('H:i') : null,
            'timezone' => $zone,
            /** The exact start in UTC. */
            'starts_at' => $this->starts_at->toIso8601String(),
            'is_test' => (bool) $this->is_test,
            'created_at' => $this->created_at,
        ];
    }
}
