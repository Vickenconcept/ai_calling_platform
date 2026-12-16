<?php

namespace App\Calling\Appointments;

use App\Calling\Tenancy\TenantContext;
use App\Models\Appointment;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Notifications\TomorrowsAppointments;
use Throwable;

/** Emails each owner the next day's appointments, the evening before in their own country. */
class AppointmentReminders
{
    private const HOUR = 17;

    public function __construct(private readonly AppointmentBook $book, private readonly TenantContext $tenant) {}

    public function sendDue(): void
    {
        $teams = Appointment::withoutGlobalScopes()->where('status', 'booked')->where('is_test', false)->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addDays(3)])->distinct()->pluck('team_id');

        foreach ($teams as $teamId) {
            try {
                $this->tenant->run((int) $teamId, fn () => $this->send((int) $teamId));
            } catch (Throwable $e) {
                report($e); // one workspace's trouble must not hold back the others
            }
        }
    }

    private function send(int $teamId): void
    {
        $zone = $this->book->timezone($teamId);
        $local = now()->setTimezone($zone);
        if ($local->hour < self::HOUR || ! CallingSetting::forTeam($teamId)->refresh()->appointment_reminders_enabled) {
            return;
        }

        $tomorrow = $local->copy()->addDay()->startOfDay();
        $due = Appointment::query()->where('status', 'booked')->where('is_test', false)->whereNull('reminded_at')
            ->whereBetween('starts_at', [$tomorrow->copy()->utc(), $tomorrow->copy()->endOfDay()->utc()])
            ->orderBy('starts_at')->get();
        $owner = Team::query()->find($teamId)?->owner();
        if ($due->isEmpty() || ! $owner) {
            return;
        }

        $lines = $due->map(fn (Appointment $a) => ($a->has_time ? $a->starts_at->copy()->setTimezone($zone)->format('g:i A') : 'No time said')
            .': '.($a->name ?: 'Unnamed').($a->phone ? " ({$a->phone})" : '').', '.$a->purpose)->all();

        $owner->notify(new TomorrowsAppointments(Team::query()->findOrFail($teamId)->slug, $tomorrow->format('l, j F'), $lines));
        Appointment::query()->whereKey($due->modelKeys())->update(['reminded_at' => now()]);
    }
}
