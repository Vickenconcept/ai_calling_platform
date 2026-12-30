<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Appointments\BookingCalendar;
use App\Calling\Mobile\AppointmentCards;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    private const TIME = [
        'date' => ['required', 'date_format:Y-m-d'],
        'start' => ['required', 'integer', 'between:0,1439'],
    ];

    private const LENGTH = ['integer', 'between:5,480'];

    public function __construct(private readonly BookingCalendar $calendar, private readonly AppointmentCards $cards) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'view' => ['nullable', Rule::in(['upcoming', 'past', 'cancelled'])],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $teamId = $request->attributes->get('team')->id;
        $today = now()->setTimezone($this->calendar->timezone($teamId))->startOfDay()->utc();
        $query = $this->cards->real();

        if (isset($data['from'])) {
            $query->where('starts_at', '>=', $this->calendar->moment($teamId, $data['from'], 0))
                ->where('starts_at', '<', $this->calendar->moment($teamId, CarbonImmutable::parse($data['to'])->addDay()->toDateString(), 0));
        } else {
            match ($data['view'] ?? 'upcoming') {
                'upcoming' => $query->where('status', 'booked')->where('starts_at', '>=', $today),
                'past' => $query->where(fn ($q) => $q->whereIn('status', ['done', 'missed'])->orWhere(fn ($gone) => $gone->where('status', 'booked')->where('starts_at', '<', $today))),
                'cancelled' => $query->where('status', 'cancelled'),
            };
        }
        $order = ($data['view'] ?? null) === 'past' && ! isset($data['from']) ? 'desc' : 'asc';
        $page = $query->orderBy('starts_at', $order)->orderBy('id', $order)->cursorPaginate(Format::limit($request));

        return response()->json(['items' => $this->cards->cards($teamId, $page->items()), 'nextCursor' => $page->nextCursor()?->encode()]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'length' => ['required', ...self::LENGTH],
            'ignore' => ['nullable', 'integer'],
        ]);
        if (CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) > 31) {
            throw ValidationException::withMessages(['to' => 'Ask for 31 days at most.']);
        }

        return response()->json([
            'length' => (int) $data['length'],
            'days' => $this->calendar->free($request->attributes->get('team')->id, $data['from'], $data['to'], (int) $data['length'], isset($data['ignore']) ? (int) $data['ignore'] : null),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(self::TIME + [
            'contactId' => ['required', 'integer'], 'length' => ['required', ...self::LENGTH], 'service' => ['required', 'string', 'max:160'],
        ]);
        $teamId = $request->attributes->get('team')->id;
        $contact = Contact::query()->find($data['contactId']) ?? throw ValidationException::withMessages(['contactId' => 'That contact is not there any more.']);

        $made = $this->calendar->alone($teamId, function () use ($teamId, $data, $contact, $request) {
            return Appointment::query()->create([
                'name' => $contact->name ? mb_substr($contact->name, 0, 120) : null, 'phone' => $contact->phone_e164, 'purpose' => $data['service'],
                'starts_at' => $this->open($teamId, $data['date'], (int) $data['start'], (int) $data['length']),
                'length_minutes' => (int) $data['length'], 'has_time' => true, 'status' => 'booked', 'booked_by' => $request->user()->id,
            ]);
        });

        return response()->json($this->cards->card($made->refresh()), 201);
    }

    public function update(Request $request, string $appointment): JsonResponse
    {
        $found = $this->cards->real()->findOrFail($appointment);
        if ($request->has('status')) {
            return $this->mark($found, $request->validate(['status' => ['required', Rule::in(['cancelled', 'attended', 'missed'])]])['status']);
        }

        $data = $request->validate(self::TIME + ['length' => ['sometimes', ...self::LENGTH], 'service' => ['sometimes', 'string', 'max:160']]);
        $moved = $this->calendar->alone($found->team_id, function () use ($found, $data, $request) {
            $found->refresh();
            $length = (int) ($data['length'] ?? $found->length_minutes);
            $over = $found->status !== 'booked';
            $change = [
                'starts_at' => $this->open($found->team_id, $data['date'], (int) $data['start'], $length, $over ? null : $found->id),
                'has_time' => true, 'length_minutes' => $length, 'purpose' => $data['service'] ?? $found->purpose,
                'status' => 'booked', 'requested_starts_at' => null, 'reminded_at' => null,
            ];
            // "Book again": one that is over or was cancelled stays as the record of what happened.
            if ($over) {
                return Appointment::query()->create($change + ['name' => $found->name, 'phone' => $found->phone, 'booked_by' => $request->user()->id]);
            }
            $found->update($change);

            return $found;
        });

        return response()->json($this->cards->card($moved->refresh()));
    }

    /** Takes the time the customer asked for. */
    public function approve(string $appointment): JsonResponse
    {
        $found = $this->cards->real()->findOrFail($appointment);
        $this->calendar->alone($found->team_id, function () use ($found) {
            $found->refresh();
            if (! $this->cards->asked($found)) {
                throw MobileError::state('Nobody is asking to move this appointment.');
            }
            $wanted = CarbonImmutable::parse($found->requested_starts_at);
            if ($wanted->isPast() || ! $this->calendar->isFree($found->team_id, $wanted, $found->length_minutes, $found->id)) {
                throw new MobileError(409, 'slot_taken', 'That time is no longer free. Choose another.');
            }
            $found->update(['starts_at' => $wanted, 'has_time' => true, 'requested_starts_at' => null, 'reminded_at' => null]);
        });

        return response()->json($this->cards->card($found->refresh()));
    }

    private function mark(Appointment $found, string $status): JsonResponse
    {
        if ($found->status === 'cancelled') {
            throw MobileError::state('This appointment was cancelled.');
        }
        if ($status !== 'cancelled' && $found->starts_at->isFuture()) {
            throw MobileError::state('This appointment hasn\'t started yet.');
        }
        if ($status === 'cancelled' && $found->status !== 'booked') {
            throw MobileError::state('This appointment is already over.');
        }
        $found->update(['status' => $status === 'attended' ? 'done' : $status, 'requested_starts_at' => null]);

        return response()->json($this->cards->card($found));
    }

    /** The moment asked for, if it can be booked. */
    private function open(int $teamId, string $date, int $start, int $length, ?int $ignore = null): CarbonImmutable
    {
        $at = $this->calendar->moment($teamId, $date, $start);
        if ($at->isPast()) {
            throw ValidationException::withMessages(['start' => 'That time has passed.']);
        }
        if (! $this->calendar->takesBookingsAt($teamId, $at, $length)) {
            throw ValidationException::withMessages(['start' => 'That is outside your opening hours.']);
        }
        if (! $this->calendar->isFree($teamId, $at, $length, $ignore)) {
            throw new MobileError(409, 'slot_taken', 'That time was just taken. Choose another.');
        }

        return $at;
    }
}
