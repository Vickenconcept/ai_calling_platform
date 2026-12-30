<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Appointments\AppointmentBook;
use App\Calling\Appointments\BookingCalendar;
use App\Calling\Insights\CallAnalysis;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CallingSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request, AppointmentBook $book, CallAnalysis $analysis, BookingCalendar $calendar): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $zone = $book->timezone($teamId);
        $today = now()->setTimezone($zone)->startOfDay();
        $row = fn (Appointment $a) => [
            ...$a->only(['id', 'call_id', 'name', 'phone', 'purpose', 'status', 'is_test']),
            'date' => $a->starts_at->copy()->setTimezone($zone)->toDateString(),
            'asked' => $a->status === 'booked' && $a->requested_starts_at ? $a->requested_starts_at->copy()->setTimezone($zone)->format('Y-m-d H:i') : null,
            'time' => $a->has_time ? $a->starts_at->copy()->setTimezone($zone)->format('H:i') : null,
        ];

        return Inertia::render('calling/Appointments', [
            'upcoming' => Appointment::query()->where('status', 'booked')->where('starts_at', '>=', $today->copy()->utc())
                ->orderBy('starts_at')->limit(200)->get()->map($row),
            // Done, cancelled, or a day that has gone by.
            'earlier' => Appointment::query()->where(fn ($q) => $q->where('status', '!=', 'booked')->orWhere('starts_at', '<', $today->copy()->utc()))
                ->orderByDesc('starts_at')->limit(50)->get()->map($row),
            'today' => $today->toDateString(),
            'booking' => $calendar->settings($teamId),
            'reading' => $analysis->switchedOn($teamId),
        ]);
    }

    /** When the workspace can be booked, and for what. The phone app books inside these. */
    public function booking(Request $request): RedirectResponse
    {
        $time = ['required', 'date_format:H:i'];
        $data = $request->validate([
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['distinct', Rule::in(BookingCalendar::DAYS)],
            'opens' => $time,
            'closes' => [...$time, 'after:opens'],
            'break' => ['required', 'boolean'],
            'break_start' => ['nullable', 'required_if_accepted:break', 'date_format:H:i', 'after_or_equal:opens'],
            'break_end' => ['nullable', 'required_if_accepted:break', 'date_format:H:i', 'after:break_start', 'before_or_equal:closes'],
            'services' => ['required', 'array', 'min:1', 'max:12'],
            'services.*' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'lengths' => ['required', 'array', 'min:1', 'max:6'],
            'lengths.*' => ['integer', 'distinct', 'between:5,480'],
        ], ['closes.after' => 'Closing time must be after opening time.', 'break_end.after' => 'The break must end after it starts.', 'days.required' => 'Choose at least one day.', 'services.required' => 'Add at least one service.', 'lengths.required' => 'Choose at least one length.']);
        $minutes = fn (string $clock): int => (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3);
        $lengths = array_map(intval(...), $data['lengths']);
        sort($lengths);

        CallingSetting::forTeam($request->attributes->get('team')->id)->update(['booking' => [
            'days' => array_values(array_intersect(BookingCalendar::DAYS, $data['days'])),
            'opens' => $minutes($data['opens']),
            'closes' => $minutes($data['closes']),
            'lunch' => $data['break'] ? ['start' => $minutes($data['break_start']), 'end' => $minutes($data['break_end'])] : null,
            'services' => array_values(array_map(trim(...), $data['services'])),
            'lengths' => $lengths,
        ]]);

        return back()->with('success', 'Opening hours saved.');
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
            $appointment->fill(['starts_at' => $start->utc(), 'has_time' => $time !== null, 'reminded_at' => null, 'requested_starts_at' => null, 'status' => 'booked']);
        }
        $appointment->fill(array_intersect_key($data, ['status' => true]))->save();

        return back()->with('success', 'Appointment updated.');
    }
}
