<?php

namespace App\Http\Controllers\Api;

use App\Calling\Appointments\AppointmentBook;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

#[Group('Appointments', weight: 60)]
class AppointmentController extends Controller
{
    /**
     * List appointments
     *
     * The visits and meetings your agents arranged on calls, soonest first. Filter by `status`
     * or by `upcoming` to see only those that have not happened yet.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Appointment::STATUSES)],
            'upcoming' => ['nullable', 'boolean'],
            'include_tests' => ['nullable', 'boolean'],
        ]);

        return AppointmentResource::collection(Appointment::query()
            ->when(! $request->boolean('include_tests'), fn ($query) => $query->where('is_test', false))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($request->boolean('upcoming'), fn ($query) => $query->where('status', 'booked')->where('starts_at', '>=', now()->startOfDay()))
            ->orderBy('starts_at')->paginate(25)->withQueryString());
    }

    /**
     * Get an appointment
     */
    public function show(Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource($appointment);
    }

    /**
     * Update an appointment
     *
     * Correct what was heard or say how it went. Sending a new `date` moves the appointment, books it
     * again and makes the reminder go out again.
     */
    public function update(Request $request, Appointment $appointment, AppointmentBook $book): AppointmentResource
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(Appointment::STATUSES)],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
        ]);

        if (isset($data['date'])) {
            $time = $data['time'] ?? null;
            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.($time ?? '00:00'), $book->timezone($appointment->team_id));
            $appointment->fill(['starts_at' => $start->utc(), 'has_time' => $time !== null, 'reminded_at' => null, 'status' => 'booked']);
        }
        $appointment->fill(array_intersect_key($data, ['status' => true]))->save();

        return new AppointmentResource($appointment->refresh());
    }
}
