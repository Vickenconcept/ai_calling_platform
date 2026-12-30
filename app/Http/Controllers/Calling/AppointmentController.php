<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Appointments\AppointmentBook;
use App\Calling\Appointments\BookingCalendar;
use App\Calling\Insights\CallAnalysis;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CallingSetting;
use App\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request, AppointmentBook $book, CallAnalysis $analysis, BookingCalendar $calendar): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $zone = $book->timezone($teamId);
        $today = CarbonImmutable::now($zone)->startOfDay();
        $tabs = [
            'upcoming' => fn () => Appointment::query()->where('status', 'booked')->where('starts_at', '>=', $today->utc()),
            // Someone must say how it went, or answer a request to move.
            'update' => fn () => Appointment::query()->where('status', 'booked')->where(fn ($q) => $q->where('starts_at', '<', $today->utc())->orWhereNotNull('requested_starts_at')),
            'past' => fn () => Appointment::query()->whereIn('status', ['done', 'missed']),
            'cancelled' => fn () => Appointment::query()->where('status', 'cancelled'),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'upcoming';
        $order = in_array($tab, ['upcoming', 'update'], true) ? 'asc' : 'desc';
        $real = fn () => Appointment::query()->where('is_test', false);

        return Inertia::render('calling/Appointments', [
            'tab' => $tab,
            'counts' => array_map(fn ($rows) => $rows()->count(), $tabs),
            'figures' => [
                'today' => $real()->where('status', 'booked')->where('starts_at', '>=', $today->utc())->where('starts_at', '<', $today->addDay()->utc())->count(),
                'week' => $real()->where('status', 'booked')->where('starts_at', '>=', $today->utc())->where('starts_at', '<', $today->addDays(7)->utc())->count(),
                'calls' => $real()->whereNotNull('call_id')->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'appointments' => $tabs[$tab]()->with('booker:id,name')->orderBy('starts_at', $order)->orderBy('id', $order)->paginate(20)->withQueryString()
                ->through(fn (Appointment $a) => [
                    ...$a->only(['id', 'call_id', 'name', 'phone', 'purpose', 'status', 'is_test']),
                    'date' => $a->starts_at->copy()->setTimezone($zone)->toDateString(),
                    'asked' => $a->status === 'booked' && $a->requested_starts_at ? $a->requested_starts_at->copy()->setTimezone($zone)->format('Y-m-d H:i') : null,
                    'time' => $a->has_time ? $a->starts_at->copy()->setTimezone($zone)->format('H:i') : null,
                    'length' => $a->has_time ? $a->length_minutes : null,
                    'started' => $a->starts_at->isPast(),
                    'booked_by' => $a->booker?->name,
                ]),
            'today' => $today->toDateString(),
            'booking' => $calendar->settings($teamId),
            'reading' => $analysis->switchedOn($teamId),
            'reminders' => (bool) CallingSetting::forTeam($teamId)->appointment_reminders_enabled,
        ]);
    }

    /** A week of days with the times still open on each, from the day asked for or the next one with room. */
    public function free(Request $request, BookingCalendar $calendar): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'length' => ['required', 'integer', 'between:5,480']]);
        $teamId = $request->attributes->get('team')->id;
        $free = fn (CarbonImmutable $from, int $days): array => $calendar->free($teamId, $from->toDateString(), $from->addDays($days - 1)->toDateString(), (int) $data['length']);
        $from = CarbonImmutable::now($calendar->timezone($teamId));

        if (isset($data['from'])) {
            $from = CarbonImmutable::parse($data['from']);
        } elseif ($next = collect($free($from, 31))->first(fn (array $day) => $day['starts'] !== [])) {
            $from = CarbonImmutable::parse($next['date']);
        }

        return response()->json(['days' => $free($from, 7)]);
    }

    /** Booked by hand: for a contact, or for the person of an earlier appointment, which stays as it was. */
    public function store(Request $request, BookingCalendar $calendar): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer', 'required_without:again'],
            'again' => ['nullable', 'integer'],
            'service' => ['required', 'string', 'max:160'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'integer', 'between:0,1439'],
            'length' => ['required', 'integer', 'between:5,480'],
        ], ['contact_id.required_without' => 'Choose who it is for.', 'start.required' => 'Choose a time.']);
        $teamId = $request->attributes->get('team')->id;
        $before = isset($data['again']) ? Appointment::query()->where('is_test', false)->findOrFail($data['again']) : null;
        $contact = $before ? null : Contact::query()->findOrFail($data['contact_id']);

        $calendar->alone($teamId, function () use ($calendar, $teamId, $data, $before, $contact, $request) {
            if (! in_array((int) $data['start'], $calendar->free($teamId, $data['date'], $data['date'], (int) $data['length'])[0]['starts'], true)) {
                throw ValidationException::withMessages(['start' => 'That time is no longer free. Choose another.']);
            }
            Appointment::query()->create([
                'name' => $before ? $before->name : ($contact->name ? mb_substr($contact->name, 0, 120) : null),
                'phone' => $before ? $before->phone : $contact->phone_e164,
                'purpose' => $data['service'], 'length_minutes' => (int) $data['length'], 'has_time' => true, 'status' => 'booked',
                'starts_at' => $calendar->moment($teamId, $data['date'], (int) $data['start']), 'booked_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Appointment booked.');
    }

    /** When the workspace can be booked, and for what. Booking by hand, here or in the phone app, stays inside these. */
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

        if (in_array($data['status'] ?? null, ['done', 'missed'], true) && $appointment->starts_at->isFuture()) {
            return back()->with('error', 'This appointment has not happened yet.');
        }
        if (isset($data['date'])) {
            $time = $data['time'] ?? null;
            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.($time ?? '00:00'), $book->timezone($appointment->team_id));
            $appointment->fill(['starts_at' => $start->utc(), 'has_time' => $time !== null, 'reminded_at' => null, 'requested_starts_at' => null, 'status' => 'booked']);
        }
        $appointment->fill(array_intersect_key($data, ['status' => true]))->save();

        return back()->with('success', 'Appointment updated.');
    }
}
