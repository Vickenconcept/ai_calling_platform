<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ContactsAndAppointmentsApiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function url(User $user, string $path): string
    {
        $this->withToken(ApiToken::issue($user, 'Phone'));

        return "/api/v1/workspaces/{$user->currentTeam->slug}/{$path}";
    }

    private function appointment(Team $team, array $attrs = []): Appointment
    {
        return Appointment::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'name' => 'Ngozi', 'phone' => '+2348030000000', 'purpose' => 'Fitting',
            'starts_at' => now()->addDay(), 'has_time' => true, 'status' => 'booked',
        ]);
    }

    public function test_a_contact_is_added_in_international_form_and_a_repeat_updates_it(): void
    {
        [$user] = $this->tenant();

        $first = $this->postJson($this->url($user, 'contacts'), ['phone' => '+234 803 123 4567', 'name' => 'Ada', 'company' => 'Acme', 'consent' => true])
            ->assertCreated()
            ->assertJsonPath('data.phone_e164', '+2348031234567')
            ->assertJsonPath('data.name', 'Ada')
            ->assertJsonPath('data.consent_status', 'granted');

        $this->postJson($this->url($user, 'contacts'), ['phone' => '+2348031234567', 'name' => 'Ada Obi'])
            ->assertOk()->assertJsonPath('data.id', $first->json('data.id'))->assertJsonPath('data.name', 'Ada Obi');
        $this->assertSame(1, Contact::query()->count());
    }

    public function test_a_local_number_is_read_with_the_workspace_country_and_nonsense_is_refused(): void
    {
        [$user, $team] = $this->tenant();

        $this->postJson($this->url($user, 'contacts'), ['phone' => 'not a number'])->assertJsonValidationErrors('phone');
        $this->postJson($this->url($user, 'contacts'), [])->assertJsonValidationErrors('phone');
        $this->postJson($this->url($user, 'contacts'), ['phone' => '+2348031234567', 'email' => 'nope'])->assertJsonValidationErrors('email');
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_declined_consent_keeps_a_new_contact_off_the_calling_list(): void
    {
        [$user] = $this->tenant();

        $this->postJson($this->url($user, 'contacts'), ['phone' => '+2348031234567', 'consent' => false])
            ->assertCreated()->assertJsonPath('data.consent_status', 'revoked')->assertJsonPath('data.do_not_call', true);
    }

    public function test_a_contact_is_read_and_its_details_changed_but_not_its_number(): void
    {
        [$user, $team] = $this->tenant();
        $contact = $this->contact($team, ['name' => 'Old']);

        $this->getJson($this->url($user, "contacts/{$contact->id}"))->assertOk()->assertJsonPath('data.name', 'Old');
        $this->putJson($this->url($user, "contacts/{$contact->id}"), ['name' => 'New', 'phone_e164' => '+2348099999999', 'consent_status' => 'granted', 'do_not_call' => true])
            ->assertOk()->assertJsonPath('data.name', 'New')->assertJsonPath('data.phone_e164', $contact->phone_e164)
            ->assertJsonPath('data.do_not_call', false);
        $this->putJson($this->url($user, "contacts/{$contact->id}"), ['email' => 'bad'])->assertJsonValidationErrors('email');
        $this->putJson($this->url($user, "contacts/{$contact->id}"), ['timezone' => 'Mars/Base'])->assertJsonValidationErrors('timezone');
    }

    public function test_another_workspaces_contacts_and_appointments_are_not_found(): void
    {
        [$user] = $this->tenant();
        [, $other] = $this->tenant();
        $contact = $this->contact($other);
        $appointment = $this->appointment($other);

        $this->getJson($this->url($user, "contacts/{$contact->id}"))->assertNotFound();
        $this->putJson($this->url($user, "contacts/{$contact->id}"), ['name' => 'Taken'])->assertNotFound();
        $this->getJson($this->url($user, "appointments/{$appointment->id}"))->assertNotFound();
        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['status' => 'done'])->assertNotFound();
        $this->assertSame('booked', $appointment->fresh()->status);
    }

    public function test_appointments_list_with_local_date_and_time_and_hide_tests_by_default(): void
    {
        [$user, $team] = $this->tenant();
        $this->appointment($team, ['name' => 'Soon', 'starts_at' => now()->addDay()]);
        $this->appointment($team, ['name' => 'Done', 'status' => 'done', 'starts_at' => now()->subDays(2)]);
        $this->appointment($team, ['name' => 'Rehearsal', 'is_test' => true]);
        $this->appointment($team, ['name' => 'Day only', 'has_time' => false, 'starts_at' => now()->addDays(2)]);

        $all = $this->getJson($this->url($user, 'appointments'))->assertOk();
        $this->assertSame(['Done', 'Soon', 'Day only'], collect($all->json('data'))->pluck('name')->all());
        $this->assertNull(collect($all->json('data'))->firstWhere('name', 'Day only')['time']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', collect($all->json('data'))->firstWhere('name', 'Soon')['time']);

        $this->getJson($this->url($user, 'appointments?status=done'))->assertJsonCount(1, 'data');
        $this->getJson($this->url($user, 'appointments?upcoming=1'))->assertJsonCount(2, 'data');
        $this->getJson($this->url($user, 'appointments?include_tests=1'))->assertJsonCount(4, 'data');
        $this->getJson($this->url($user, 'appointments?status=lost'))->assertJsonValidationErrors('status');
    }

    public function test_an_appointment_is_marked_done_or_moved_and_its_reminder_is_reset(): void
    {
        [$user, $team] = $this->tenant();
        $appointment = $this->appointment($team, ['reminded_at' => now()]);

        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.status', 'done');

        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['date' => '2030-05-17', 'time' => '14:30'])
            ->assertOk()->assertJsonPath('data.status', 'booked')->assertJsonPath('data.date', '2030-05-17')->assertJsonPath('data.time', '14:30');
        $this->assertNull($appointment->fresh()->reminded_at);

        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['date' => '2030-05-18'])
            ->assertOk()->assertJsonPath('data.time', null);
        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['date' => '17/05/2030'])->assertJsonValidationErrors('date');
        $this->putJson($this->url($user, "appointments/{$appointment->id}"), ['status' => 'lost'])->assertJsonValidationErrors('status');
    }

    public function test_a_read_only_key_can_read_appointments_but_not_change_them_or_add_contacts(): void
    {
        [$user, $team] = $this->tenant();
        $appointment = $this->appointment($team);
        $key = ApiToken::issueKey($user, $team, 'Reporting', true);
        $base = "/api/v1/workspaces/{$team->slug}";

        $this->withToken($key)->getJson("{$base}/appointments")->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($key)->putJson("{$base}/appointments/{$appointment->id}", ['status' => 'done'])->assertForbidden();
        $this->withToken($key)->postJson("{$base}/contacts", ['phone' => '+2348031234567'])->assertForbidden();
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_a_phone_app_can_sign_in_add_a_contact_and_read_its_appointments_end_to_end(): void
    {
        [$user, $team] = $this->tenant();
        $this->appointment($team);

        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Ada\'s phone'])
            ->assertOk()->json('token');
        $slug = $this->withToken($token)->getJson('/api/v1/me')->assertOk()->json('workspaces.0.slug');

        $this->withToken($token)->postJson("/api/v1/workspaces/{$slug}/contacts", ['phone' => '+2348031234567', 'name' => 'Ife'])->assertCreated();
        $this->withToken($token)->getJson("/api/v1/workspaces/{$slug}/contacts?q=Ife")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data', 'links' => ['first', 'next'], 'meta' => ['current_page', 'total']]);
        $this->withToken($token)->getJson("/api/v1/workspaces/{$slug}/appointments")->assertOk()->assertJsonPath('data.0.purpose', 'Fitting');
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
