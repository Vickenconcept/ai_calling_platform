<?php

namespace Tests\Feature\Mobile;

use App\Calling\Alerts\AppAlerts;
use App\Enums\TeamRole;
use App\Jobs\ClearPhoneAppJob;
use App\Jobs\SendPushJob;
use App\Models\Agent;
use App\Models\AppNotification;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\MobileDevice;
use App\Models\MobileSession;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
    }

    public function test_settings_change_one_at_a_time(): void
    {
        [$user] = $this->tenant();
        $this->signInOnPhone($user);

        $this->patchJson('/api/mobile/v1/me', ['notificationSettings' => ['weekly' => true]])->assertOk()
            ->assertJsonPath('notificationSettings', ['attention' => true, 'calls' => true, 'campaigns' => true, 'credit' => true, 'weekly' => true]);
        $this->patchJson('/api/mobile/v1/me', ['country' => 'GB', 'notificationSettings' => ['calls' => false]])->assertOk()
            ->assertJsonPath('country', 'GB')->assertJsonPath('notificationSettings.weekly', true)->assertJsonPath('notificationSettings.calls', false);
        $this->patchJson('/api/mobile/v1/me', ['notificationSettings' => ['other' => true]])->assertUnprocessable();
    }

    public function test_a_workspace_shows_its_own_number_and_never_a_shared_one(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $this->number($team, ['shared' => true]);

        $this->getJson($this->at($team))->assertOk()->assertJsonPath('phone', null)->assertJsonPath('role', 'Owner')
            ->assertJsonPath('routing', 'ai')->assertJsonPath('memberCount', 1)
            ->assertJsonPath('openingHours.0', ['day' => 'Mon', 'opens' => 540, 'bookableFrom' => 540, 'closes' => 1020])->assertJsonPath('breaks', []);
        $this->number($team, ['e164' => '+2348099998888']);
        $this->getJson($this->at($team))->assertJsonPath('phone', '+2348099998888');
    }

    public function test_every_page_of_another_workspace_looks_missing(): void
    {
        [$user] = $this->tenant();
        [, $other] = $this->tenant();
        $this->signInOnPhone($user);

        foreach (['', 'members', 'dashboard', 'calls', 'campaigns', 'campaign-options', 'lists', 'contacts', 'contacts/phones', 'appointments', 'analytics', 'billing', 'notifications'] as $path) {
            $this->getJson($this->at($other, $path))->assertNotFound()->assertJsonPath('error.code', 'not_found');
        }
    }

    public function test_only_owners_and_admins_choose_who_answers(): void
    {
        [, $team] = $this->tenant();
        $staff = User::factory()->create();
        $team->members()->attach($staff, ['role' => TeamRole::Member->value]);
        $this->signInOnPhone($staff);
        $this->patchJson($this->at($team), ['routing' => 'team-first'])->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->getJson($this->at($team))->assertJsonPath('role', 'Staff');
        $this->getJson($this->at($team, 'members'))->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.1.isYou', true)->assertJsonPath('items.1.role', 'Staff');

        $team->members()->updateExistingPivot($staff->id, ['role' => TeamRole::Admin->value]);
        $this->patchJson($this->at($team), ['routing' => 'ai'])->assertOk();
        // Not built yet, and saying yes would lose people's calls.
        $this->patchJson($this->at($team), ['routing' => 'team-first'])->assertServiceUnavailable();
    }

    public function test_a_new_workspace_is_ready_to_use(): void
    {
        [$user] = $this->tenant();
        $this->signInOnPhone($user);

        $id = $this->postJson('/api/mobile/v1/workspaces', ['name' => 'Swift Logistics', 'country' => 'KE'])->assertCreated()
            ->assertJsonPath('role', 'Owner')->assertJsonPath('timeZone', 'Africa/Nairobi')->json('id');
        $this->assertSame(1, Agent::withoutGlobalScopes()->where('team_id', $id)->count());
        $this->assertFalse(Team::query()->findOrFail($id)->needs_setup);
    }

    public function test_a_change_sent_twice_is_done_once(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $send = fn (string $name) => $this->withHeaders(['Idempotency-Key' => 'key-1'])->postJson($this->at($team, 'contacts'), [
            'contacts' => [['name' => $name, 'phone' => '+2348091112222']], 'newListName' => 'Phone', 'source' => 'manual', 'consentConfirmed' => true,
        ]);

        $first = $send('Zainab')->assertCreated();
        // Without the key this would be "already in your contacts".
        $this->assertSame($first->json(), $send('Zainab')->assertCreated()->json());
        $send('Other')->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
        $this->assertSame(1, Contact::withoutGlobalScopes()->count());
    }

    public function test_a_change_that_failed_can_be_sent_again_with_its_key(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $booking = ['contactId' => (string) $this->contact($team)->id, 'date' => '2027-01-04', 'start' => 600, 'length' => 30, 'service' => 'Consultation'];
        $taken = $this->appointment($team, ['starts_at' => '2027-01-04 09:00:00']);
        $send = fn () => $this->withHeaders(['Idempotency-Key' => 'key-2'])->postJson($this->at($team, 'appointments'), $booking);
        $this->travelTo('2027-01-04 06:00:00');
        $this->signInOnPhone($user);

        $send()->assertConflict();
        $taken->update(['status' => 'cancelled']);
        $send()->assertCreated();
    }

    public function test_deleting_an_account_stops_its_workspaces_now_and_erases_them_later(): void
    {
        [$user, $team] = $this->tenant();
        [, $joined] = $this->tenant();
        $joined->members()->attach($user, ['role' => TeamRole::Admin->value]);
        $colleague = User::factory()->create();
        $team->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $contact = $this->contact($team);
        ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads'])->attachContacts([$contact->id]);
        $this->pastCall($team, ['contact_id' => $contact->id]);
        $this->appointment($team);
        $this->signInOnPhone($user);

        $this->deleteJson('/api/mobile/v1/me', ['confirm' => 'yes'])->assertUnprocessable();
        $this->deleteJson('/api/mobile/v1/me', ['confirm' => 'DELETE'])->assertStatus(202)->assertJsonPath('status', 'deleting');
        $this->assertModelMissing($user);
        $this->assertSoftDeleted($team);
        $this->assertNotSoftDeleted($joined);
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized();
        $this->signInOnPhone($colleague);
        $this->getJson($this->at($team))->assertNotFound();

        (new ClearPhoneAppJob)->handle();
        $this->assertDatabaseHas('teams', ['id' => $team->id]);
        $this->travel(8)->days();
        (new ClearPhoneAppJob)->handle();
        foreach (['teams' => 'id', 'contacts' => 'team_id', 'calls' => 'team_id', 'appointments' => 'team_id'] as $table => $column) {
            $this->assertDatabaseMissing($table, [$column => $team->id]);
        }
        $this->assertDatabaseHas('teams', ['id' => $joined->id]);
        $this->assertSame(0, MobileSession::query()->where('user_id', $user->id)->count());
    }

    public function test_an_alert_reaches_everyone_who_wants_it_without_showing_details_on_a_locked_screen(): void
    {
        [$user, $team] = $this->tenant();
        $quiet = User::factory()->create(['notification_settings' => ['attention' => false]]);
        $team->members()->attach($quiet, ['role' => TeamRole::Member->value]);
        $this->signInOnPhone($user);
        $this->putJson('/api/mobile/v1/me/devices/d6b0c6b2-0c1e-4e6e', ['platform' => 'android', 'pushToken' => 'ExponentPushToken[x]'])->assertNoContent();
        $call = $this->pastCall($team, ['urgent' => true, 'summary' => 'Asked about test results.']);

        app(AppAlerts::class)->callEnded($call);
        app(AppAlerts::class)->callEnded($call); // heard of twice
        $this->assertSame([$user->id], AppNotification::withoutGlobalScopes()->pluck('user_id')->all());

        $push = Queue::pushed(SendPushJob::class)->sole();
        Http::fake(['*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $push->handle();
        Http::assertSent(fn ($request) => $request[0]['to'] === 'ExponentPushToken[x]' && $request[0]['channelId'] === 'urgent'
            && $request[0]['data']['workspaceId'] === (string) $team->id && ! str_contains($request->body(), 'test results'));
        $this->assertNull(MobileDevice::query()->sole()->push_token);

        $id = $this->getJson($this->at($team, 'notifications'))->assertOk()->assertJsonPath('unreadCount', 1)
            ->assertJsonPath('items.0.type', 'attention')->assertJsonPath('items.0.callId', (string) $call->id)->json('items.0.id');
        $this->postJson($this->at($team, 'notifications/read'), ['ids' => [$id]])->assertOk()->assertJsonPath('unreadCount', 0);
    }

    public function test_a_phone_that_changes_hands_only_gets_the_new_persons_alerts(): void
    {
        [$first] = $this->tenant();
        [$second] = $this->tenant();
        foreach ([$first, $second] as $user) {
            $this->signInOnPhone($user);
            $this->putJson('/api/mobile/v1/me/devices/d6b0c6b2-0c1e-4e6e', ['platform' => 'ios', 'pushToken' => 'ExponentPushToken[x]'])->assertNoContent();
        }
        $this->assertSame($second->id, MobileDevice::query()->sole()->user_id);
    }

    public function test_the_billing_address_opens_the_current_workspace(): void
    {
        [$user, $team] = $this->tenant();
        $this->get('/billing')->assertRedirect(route('login'));
        $this->actingAs($user)->get('/billing')->assertRedirect(route('calling.billing.index', ['current_team' => $team->slug]));
    }
}
