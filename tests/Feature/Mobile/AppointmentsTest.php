<?php

namespace Tests\Feature\Mobile;

use App\Calling\Appointments\AppointmentBook;
use App\Models\Appointment;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

class AppointmentsTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        $this->travelTo('2026-12-30 11:10:00'); // a Wednesday, 12:10 in Lagos
        [$this->user, $this->team] = $this->tenant();
        $this->signInOnPhone($this->user);
    }

    /** @return array<string, mixed> */
    private function booking(array $change = []): array
    {
        return $change + ['contactId' => (string) $this->contact($this->team)->id, 'date' => '2026-12-31', 'start' => 600, 'length' => 45, 'service' => 'Consultation'];
    }

    public function test_free_times_leave_out_the_past_breaks_closed_days_and_what_is_booked(): void
    {
        $this->actingAs($this->user)->put(route('calling.appointments.hours', ['current_team' => $this->team->slug]), [
            'days' => ['Thu', 'Wed'], 'opens' => '11:30', 'closes' => '15:00', 'break' => true, 'break_start' => '13:00', 'break_end' => '13:30',
            'services' => ['Cleaning'], 'lengths' => [60, 30],
        ])->assertSessionHasNoErrors();
        $taken = $this->appointment($this->team, ['starts_at' => '2026-12-31 13:00:00', 'length_minutes' => 30]); // 14:00

        $get = fn (string $more = '') => $this->getJson($this->at($this->team, "availability?from=2026-12-30&to=2027-01-01&length=30{$more}"))->assertOk()->json('days');
        $this->assertSame([
            ['date' => '2026-12-30', 'open' => true, 'starts' => [750, 810, 840, 870]],
            ['date' => '2026-12-31', 'open' => true, 'starts' => [690, 720, 750, 810, 870]],
            ['date' => '2027-01-01', 'open' => false, 'starts' => []],
        ], $get());
        $this->assertContains(840, $get("&ignore={$taken->id}")[1]['starts']);
        $this->getJson($this->at($this->team))->assertJsonPath('appointmentLengths', [30, 60])->assertJsonPath('services.0.name', 'Cleaning')->assertJsonPath('breaks.0.start', 780);
        $this->getJson($this->at($this->team, 'availability?from=2026-12-30&to=2027-03-01&length=30'))->assertUnprocessable();
    }

    public function test_opening_hours_must_make_sense(): void
    {
        $url = route('calling.appointments.hours', ['current_team' => $this->team->slug]);
        $this->actingAs($this->user)->put($url, ['days' => [], 'opens' => '17:00', 'closes' => '09:00', 'break' => true, 'services' => [], 'lengths' => []])
            ->assertSessionHasErrors(['days', 'closes', 'break_start', 'break_end', 'services', 'lengths']);
        $this->assertNull(CallingSetting::forTeam($this->team->id)->booking);
    }

    public function test_a_time_is_booked_once(): void
    {
        $this->postJson($this->at($this->team, 'appointments'), $this->booking())->assertCreated()->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('date', '2026-12-31')->assertJsonPath('start', 600)->assertJsonPath('agent', null)->assertJsonPath('hasTime', true);
        $this->postJson($this->at($this->team, 'appointments'), $this->booking(['start' => 630]))->assertConflict()->assertJsonPath('error.code', 'slot_taken');
        $this->postJson($this->at($this->team, 'appointments'), $this->booking(['start' => 645]))->assertCreated();

        foreach ([['date' => '2026-12-30', 'start' => 600], ['start' => 480], ['start' => 1000], ['date' => '2027-01-02']] as $wrong) {
            $this->postJson($this->at($this->team, 'appointments'), $this->booking($wrong))->assertUnprocessable();
        }
        [, $other] = $this->tenant();
        $this->postJson($this->at($this->team, 'appointments'), $this->booking(['start' => 900, 'contactId' => (string) $this->contact($other)->id]))->assertUnprocessable();
        $this->assertSame('2026-12-31 09:00:00', Appointment::withoutGlobalScopes()->orderBy('id')->first()->starts_at->toDateTimeString());
    }

    public function test_the_lists_split_what_is_coming_from_what_is_over(): void
    {
        $soon = $this->appointment($this->team, ['starts_at' => '2026-12-30 15:00:00']);
        $later = $this->appointment($this->team, ['starts_at' => '2027-01-05 09:00:00']);
        $dateOnly = $this->appointment($this->team, ['starts_at' => '2027-01-05 23:00:00', 'has_time' => false]);
        $gone = $this->appointment($this->team, ['starts_at' => '2026-12-28 09:00:00']);
        $done = $this->appointment($this->team, ['starts_at' => '2026-12-29 09:00:00', 'status' => 'done']);
        $off = $this->appointment($this->team, ['starts_at' => '2027-01-02 09:00:00', 'status' => 'cancelled']);
        $this->appointment($this->team, ['is_test' => true]);
        $ids = fn (string $query) => array_map(intval(...), array_column($this->getJson($this->at($this->team, "appointments?{$query}"))->assertOk()->json('items'), 'id'));

        $this->assertSame([$soon->id, $later->id, $dateOnly->id], $ids('view=upcoming'));
        $this->assertSame([$done->id, $gone->id], $ids('view=past'));
        $this->assertSame([$off->id], $ids('view=cancelled'));
        $this->assertSame([$soon->id, $off->id], $ids('from=2026-12-30&to=2027-01-02'));
        $next = $this->getJson($this->at($this->team, 'appointments?view=upcoming&limit=2'))->json('nextCursor');
        $this->getJson($this->at($this->team, "appointments?view=upcoming&limit=2&cursor={$next}"))->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.status', 'pending')->assertJsonPath('items.0.date', '2027-01-06')->assertJsonPath('items.0.start', 540);
    }

    public function test_moving_and_marking_an_appointment(): void
    {
        $a = $this->appointment($this->team, ['starts_at' => '2026-12-31 09:00:00']);
        $url = $this->at($this->team, "appointments/{$a->id}");

        $this->patchJson($url, ['status' => 'attended'])->assertConflict()->assertJsonPath('error.code', 'invalid_state');
        $this->patchJson($url, ['date' => '2026-12-31', 'start' => 615, 'length' => 60, 'service' => 'Cleaning'])->assertOk()->assertJsonPath('id', (string) $a->id)
            ->assertJsonPath('start', 615)->assertJsonPath('length', 60)->assertJsonPath('service', 'Cleaning');
        $this->travelTo('2026-12-31 10:00:00');
        $this->signInOnPhone($this->user);
        $this->patchJson($url, ['status' => 'missed'])->assertOk()->assertJsonPath('status', 'missed');
        $this->patchJson($url, ['status' => 'cancelled'])->assertConflict();

        // Booking again keeps the record of the one they missed.
        $this->patchJson($url, ['date' => '2027-01-04', 'start' => 600])->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('name', $a->name);
        $this->assertSame(['missed', 2], [$a->refresh()->status, Appointment::withoutGlobalScopes()->count()]);
    }

    public function test_a_change_asked_for_on_a_call_waits_for_a_person_when_the_time_is_taken(): void
    {
        $a = $this->appointment($this->team, ['phone' => '+2348035550192', 'starts_at' => '2026-12-31 09:00:00']);
        $inTheWay = $this->appointment($this->team, ['phone' => '+2348000000001', 'starts_at' => '2027-01-04 08:00:00']);
        app(AppointmentBook::class)->record($this->pastCall($this->team), ['change' => 'moved', 'date' => '2027-01-04', 'time' => '09:00']);

        $url = $this->at($this->team, "appointments/{$a->id}");
        $this->getJson($this->at($this->team, 'appointments'))->assertJsonPath('items.0.status', 'reschedule')->assertJsonPath('items.0.request', ['date' => '2027-01-04', 'start' => 540]);
        $this->postJson("{$url}/approve")->assertConflict()->assertJsonPath('error.code', 'slot_taken');
        $inTheWay->update(['status' => 'cancelled']);
        $this->postJson("{$url}/approve")->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('request', null)->assertJsonPath('date', '2027-01-04');
        $this->postJson("{$url}/approve")->assertConflict()->assertJsonPath('error.code', 'invalid_state');
    }
}
