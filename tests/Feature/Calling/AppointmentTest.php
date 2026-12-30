<?php

namespace Tests\Feature\Calling;

use App\Calling\Insights\CallAnalyst;
use App\Jobs\AnalyseCallJob;
use App\Jobs\SendAppointmentRemindersJob;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TomorrowsAppointments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['ai.providers.openai.key' => 'test-key', 'calling.analysis.monthly_limit' => 100]);
        Notification::fake();
        $this->travelTo('2026-12-17 09:00:00'); // a Thursday
        [$this->user, $this->team] = $this->tenant();
        CallingSetting::forTeam($this->team->id)->update(['country' => 'NG']); // UTC+1
    }

    private function read(string $change, string $date = '2026-12-18', string $time = '10:00'): void
    {
        static $n = 0;
        $n++;
        CallAnalyst::fake(fn () => ['mood' => 'happy', 'urgent' => false, 'items' => [], 'appointment' => [
            'change' => $change, 'date' => $date, 'time' => $time, 'purpose' => 'check-up', 'name' => 'Bola',
        ]]);
        $call = Call::withoutGlobalScopes()->create([
            'team_id' => $this->team->id, 'idempotency_key' => "appt-{$n}", 'to_number' => '+2348022222222', 'status' => 'completed',
            'transcript' => 'User: Friday at ten is fine.',
        ]);
        AnalyseCallJob::dispatchSync($call->id);
    }

    /** @return list<string> */
    private function statuses(): array
    {
        return Appointment::withoutGlobalScopes()->orderBy('id')->pluck('status')->all();
    }

    public function test_an_agreed_day_is_written_down_in_the_workspaces_own_time(): void
    {
        $this->read('booked');

        $appointment = Appointment::withoutGlobalScopes()->sole();
        $this->assertSame(['Bola', '+2348022222222', 'check-up', '2026-12-18 09:00'], [$appointment->name, $appointment->phone, $appointment->purpose, $appointment->starts_at->format('Y-m-d H:i')]);
        $this->actingAs($this->user)->get("/{$this->team->slug}/calling/appointments")
            ->assertInertia(fn ($page) => $page->where('appointments.data.0.time', '10:00')->where('appointments.data.0.date', '2026-12-18')->where('counts.upcoming', 1)->where('figures.calls', 1));
    }

    public function test_a_move_or_cancellation_replaces_the_earlier_day_and_misread_dates_are_dropped(): void
    {
        $this->read('booked');
        $this->read('moved', '2026-12-21');
        $this->assertSame(['cancelled', 'booked'], $this->statuses());

        $this->read('booked', '2026-12-01');
        $this->read('booked', '2026-02-30');
        $this->read('none');
        $this->assertSame(['cancelled', 'booked'], $this->statuses());

        $this->read('cancelled', '', '');
        $this->assertSame(['cancelled', 'cancelled'], $this->statuses());
    }

    public function test_the_owner_is_emailed_once_the_evening_before(): void
    {
        $this->read('booked');

        SendAppointmentRemindersJob::dispatchSync(); // 10 am in Lagos: too early
        Notification::assertNothingSentTo($this->user);

        $this->travelTo('2026-12-17 16:30:00');
        SendAppointmentRemindersJob::dispatchSync();
        SendAppointmentRemindersJob::dispatchSync();

        Notification::assertSentToTimes($this->user, TomorrowsAppointments::class, 1);
        Notification::assertSentTo($this->user, TomorrowsAppointments::class, fn ($n) => str_contains($n->lines[0], '10:00 AM: Bola'));
    }

    public function test_each_tab_shows_its_own_appointments(): void
    {
        $make = fn (string $status, string $when, array $more = []) => Appointment::factory()->create($more + ['team_id' => $this->team->id, 'status' => $status, 'starts_at' => $when])->id;
        $soon = $make('booked', '2026-12-18 09:00');
        $moving = $make('booked', '2026-12-19 09:00', ['requested_starts_at' => '2026-12-21 09:00']);
        $gone = $make('booked', '2026-12-15 09:00');
        $missed = $make('missed', '2026-12-14 09:00');
        $cancelled = $make('cancelled', '2026-12-20 09:00');

        foreach (['upcoming' => [$soon, $moving], 'update' => [$gone, $moving], 'past' => [$missed], 'cancelled' => [$cancelled], 'nonsense' => [$soon, $moving]] as $tab => $ids) {
            $this->actingAs($this->user)->get("/{$this->team->slug}/calling/appointments?tab={$tab}")
                ->assertInertia(fn ($page) => $page->where('appointments.data', fn ($rows) => collect($rows)->pluck('id')->all() === $ids));
        }
    }

    public function test_how_it_went_cannot_be_said_before_it_happens(): void
    {
        $appointment = Appointment::factory()->create(['team_id' => $this->team->id, 'status' => 'booked', 'starts_at' => now()->addDay()]);
        $url = "/{$this->team->slug}/calling/appointments/{$appointment->id}";

        $this->actingAs($this->user)->put($url, ['status' => 'done'])->assertSessionHas('error');
        $this->assertSame('booked', $appointment->fresh()->status);

        $this->travel(2)->days();
        $this->put($url, ['status' => 'done']);
        $this->assertSame('done', $appointment->fresh()->status);
    }

    public function test_only_its_own_workspace_can_change_an_appointment(): void
    {
        $appointment = Appointment::factory()->create(['team_id' => $this->team->id]);
        [$other, $theirs] = $this->tenant();

        $this->actingAs($other)->put("/{$theirs->slug}/calling/appointments/{$appointment->id}", ['status' => 'cancelled'])->assertNotFound();

        $this->actingAs($this->user)->put("/{$this->team->slug}/calling/appointments/{$appointment->id}", ['date' => '2026-12-22', 'time' => null])->assertSessionHasNoErrors();
        $this->assertSame([false, '2026-12-21 23:00'], [$appointment->refresh()->has_time, $appointment->starts_at->format('Y-m-d H:i')]);
    }
}
