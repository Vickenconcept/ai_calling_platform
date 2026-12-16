<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Appointments\AppointmentBook;
use App\Calling\Insights\CallAnalysis;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request, AppointmentBook $book, CallAnalysis $analysis): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $zone = $book->timezone($teamId);
        $today = now()->setTimezone($zone)->startOfDay();
        $row = fn (Appointment $a) => [
            ...$a->only(['id', 'call_id', 'name', 'phone', 'purpose', 'status', 'is_test']),
            'date' => $a->starts_at->copy()->setTimezone($zone)->toDateString(),
            'time' => $a->has_time ? $a->starts_at->copy()->setTimezone($zone)->format('H:i') : null,
        ];

        return Inertia::render('calling/Appointments', [
            'upcoming' => Appointment::query()->where('status', 'booked')->where('starts_at', '>=', $today->copy()->utc())
                ->orderBy('starts_at')->limit(200)->get()->map($row),
            // Done, cancelled, or a day that has gone by.
            'earlier' => Appointment::query()->where(fn ($q) => $q->where('status', '!=', 'booked')->orWhere('starts_at', '<', $today->copy()->utc()))
                ->orderByDesc('starts_at')->limit(50)->get()->map($row),
            'today' => $today->toDateString(),
            'reading' => $analysis->switchedOn($teamId),
        ]);
    }

    /** The owner corrects what was heard, or says how it went. */
    public function update(Request $request, Appointment $appointment, AppointmentBook $book): RedirectResponse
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

        return back()->with('success', 'Appointment updated.');
    }
}
