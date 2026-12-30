<?php

namespace Tests\Feature\Calling;

use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

/** What the phone app could do and the website could not: both now work on the same calls, bookings and drafts. */
class SharedWithThePhoneAppTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config(['inertia.ssr.enabled' => false]);
        $this->travelTo('2026-12-17 09:00:00'); // a Thursday, 10:00 in Lagos
        [$this->user, $this->team] = $this->tenant();
        $this->actingAs($this->user);
    }

    private function url(string $path): string
    {
        return "/{$this->team->slug}/calling/{$path}";
    }

    public function test_callers_who_need_a_person_wait_until_someone_on_the_team_handles_them(): void
    {
        $urgent = $this->pastCall($this->team, ['urgent' => true, 'summary' => 'Bleeding']);
        $this->pastCall($this->team);
        $this->pastCall($this->team, ['outcome' => 'callback_requested', 'handled_at' => now()]);

        $this->get($this->url('calls?show=waiting'))->assertInertia(fn ($page) => $page->where('counts.waiting', 1)->has('calls.data', 1)->where('calls.data.0.id', $urgent->id));
        $this->get("/{$this->team->slug}/dashboard")->assertInertia(fn ($page) => $page->where('waiting.count', 1)
            ->where('waiting.calls.0.why', 'Bleeding')
            ->where('waiting.calls.0.name', $urgent->to_number)); // the caller, never our own line

        $this->put($this->url("calls/{$urgent->id}/handled"), ['handled' => true])->assertSessionHas('success');
        $this->get($this->url("calls/{$urgent->id}"))->assertInertia(fn ($page) => $page->where('waiting', false)->where('handled.by', $this->user->name));
        $this->get("/{$this->team->slug}/dashboard")->assertInertia(fn ($page) => $page->where('waiting.count', 0));

        $this->put($this->url("calls/{$urgent->id}/handled"), ['handled' => false]);
        $this->assertSame(1, Call::withoutGlobalScopes()->waitingForPerson()->count());
    }

    public function test_a_call_of_another_workspace_cannot_be_handled(): void
    {
        [, $other] = $this->tenant();
        $call = $this->pastCall($other, ['urgent' => true]);

        $this->put($this->url("calls/{$call->id}/handled"), ['handled' => true])->assertNotFound();
        $this->assertNull($call->fresh()->handled_at);
    }

    public function test_the_bell_shows_only_my_own_lines_and_marks_them_read(): void
    {
        $colleague = User::factory()->create();
        $line = fn (User $user, string $title) => AppNotification::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'user_id' => $user->id, 'type' => 'credit', 'title' => $title, 'body' => 'x']);
        $line($this->user, 'First');
        $second = $line($this->user, 'Second');
        $theirs = $line($colleague, 'Theirs');

        $this->getJson($this->url('alerts'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Second');
        $this->get($this->url('live'))->assertInertia(fn ($page) => $page->where('alerts', 2));

        $this->put($this->url('alerts/read'), ['id' => $second->id]);
        $this->get($this->url('live'))->assertInertia(fn ($page) => $page->where('alerts', 1));
        $this->put($this->url('alerts/read'));
        $this->get($this->url('live'))->assertInertia(fn ($page) => $page->where('alerts', 0));
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_one_notification_switch_changes_and_the_others_stay(): void
    {
        $this->put('/settings/notifications', ['calls' => false, 'nonsense' => true])->assertSessionHasNoErrors();

        $this->get('/settings/notifications')->assertInertia(fn ($page) => $page->component('settings/Notifications')
            ->where('switches', ['attention' => true, 'calls' => false, 'campaigns' => true, 'credit' => true, 'weekly' => false]));
    }

    public function test_an_appointment_is_booked_by_hand_only_at_a_free_time(): void
    {
        $contact = $this->contact($this->team, ['name' => 'Bola']);
        $booking = ['contact_id' => $contact->id, 'service' => 'Consultation', 'date' => '2026-12-18', 'start' => 600, 'length' => 45];

        $this->getJson($this->url('appointments/free?from=2026-12-18&length=45'))->assertJsonCount(7, 'days')->assertJsonPath('days.0.starts.0', 540)->assertJsonPath('days.1.open', false);
        $this->post($this->url('appointments'), $booking)->assertSessionHasNoErrors();

        $made = Appointment::withoutGlobalScopes()->sole();
        $this->assertSame(['Bola', $contact->phone_e164, '2026-12-18 09:00', 45, $this->user->id], [$made->name, $made->phone, $made->starts_at->format('Y-m-d H:i'), $made->length_minutes, $made->booked_by]);

        $this->travelTo('2026-12-18 18:00:00'); // Friday evening: the next day with room is Monday
        $this->getJson($this->url('appointments/free?length=30'))->assertJsonPath('days.0.date', '2026-12-21');
        $this->travelTo('2026-12-17 09:00:00');

        $this->post($this->url('appointments'), ['start' => 630] + $booking)->assertSessionHasErrors('start'); // runs into the first
        $this->post($this->url('appointments'), ['date' => '2026-12-20'] + $booking)->assertSessionHasErrors('start'); // a Sunday
        $this->assertSame(1, Appointment::withoutGlobalScopes()->count());
    }

    public function test_booking_again_makes_a_new_appointment_and_keeps_the_old_one(): void
    {
        $old = $this->appointment($this->team, ['name' => 'Bola', 'phone' => '+2348030000009', 'status' => 'missed', 'starts_at' => now()->subDay()]);

        $this->post($this->url('appointments'), ['again' => $old->id, 'service' => 'Visit', 'date' => '2026-12-18', 'start' => 540, 'length' => 30])->assertSessionHasNoErrors();

        $this->assertSame('missed', $old->fresh()->status);
        $this->assertSame(['Bola', 'booked'], array_values(Appointment::withoutGlobalScopes()->latest('id')->first()->only(['name', 'status'])));
    }

    public function test_nobody_can_book_another_workspaces_contact_or_appointment(): void
    {
        [, $other] = $this->tenant();
        $booking = ['service' => 'Visit', 'date' => '2026-12-18', 'start' => 540, 'length' => 30];

        $this->post($this->url('appointments'), ['contact_id' => $this->contact($other)->id] + $booking)->assertNotFound();
        $this->post($this->url('appointments'), ['again' => $this->appointment($other)->id] + $booking)->assertNotFound();
        $this->assertSame(0, Appointment::withoutGlobalScopes()->where('team_id', $this->team->id)->count());
    }

    public function test_a_draft_starts_only_once_someone_says_everyone_agreed(): void
    {
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->number($this->team), ['status' => 'draft']);
        $this->enroll($campaign, $this->contact($this->team));

        $this->post($this->url("campaigns/{$campaign->id}/start"))->assertSessionHasErrors('agreed');
        $this->assertSame('draft', $campaign->fresh()->status);

        $this->post($this->url("campaigns/{$campaign->id}/start"), ['agreed' => true])->assertSessionHasNoErrors();
        $this->assertSame(['running', $this->user->id], array_values($campaign->fresh()->only(['status', 'consent_confirmed_by'])));

        $campaign->update(['status' => 'paused']);
        $this->post($this->url("campaigns/{$campaign->id}/start")); // already said, so carrying on asks nothing
        $this->assertSame('running', $campaign->fresh()->status);
    }

    public function test_the_likely_cost_is_known_before_starting(): void
    {
        config(['calling.mobile.estimated_minutes' => 2, 'calling.billing.allow_negative_balance' => false]);
        $this->team->forceFill(['trial_ends_at' => null])->save();
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->number($this->team), ['status' => 'draft']);
        $people = [$this->contact($this->team), $this->contact($this->team)];
        array_map(fn ($c) => $this->enroll($campaign, $c), $people);

        $before = $this->getJson($this->url("campaigns/{$campaign->id}/estimate"))->assertOk()->assertJsonPath('people', 2)->json();
        $picking = $this->postJson($this->url('campaigns/audience'), ['contact_ids' => array_column($people, 'id')])->assertOk()->json();

        $this->assertGreaterThan(0, $before['cost_cents']);
        $this->assertSame($before['cost_cents'], $picking['cost_cents']);
        $this->assertSame($before['cost_cents'], $before['short_cents']);
    }

    public function test_a_draft_left_unfinished_in_the_phone_app_is_finished_here(): void
    {
        $this->agent($this->team);
        $chosen = $this->agent($this->team, ['name' => 'Tolu']);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'name' => 'Leads']);
        $draft = $this->campaign($this->team, $chosen, $this->number($this->team), ['status' => 'draft', 'setup' => ['goalId' => 'survey', 'agentId' => null, 'listId' => $list->id, 'hoursId' => null, 'days' => []]]);
        $person = $this->contact($this->team);
        $form = ['name' => 'Survey', 'agent_id' => $chosen->id, 'brief' => 'Ask how it went.', 'timezone' => 'Africa/Lagos', 'calling_hours_start' => '10:00', 'calling_hours_end' => '16:00', 'calling_days' => [1, 6], 'contact_ids' => [$person->id]];

        $this->put($this->url("campaigns/{$draft->id}"), $form)->assertSessionHasNoErrors();

        $draft->refresh();
        $this->assertSame(['Survey', 'Ask how it went.', $chosen->id], array_values($draft->only(['name', 'brief', 'agent_id'])));
        $this->assertEquals(['goalId' => 'survey', 'agentId' => (string) $chosen->id, 'listId' => null, 'hoursId' => '10:00-16:00', 'days' => ['Mon', 'Sat']], $draft->setup);
        $this->post($this->url("campaigns/{$draft->id}/start"), ['agreed' => true]);
        $this->assertSame('running', $draft->fresh()->status);

        $this->put($this->url("campaigns/{$draft->id}"), ['name' => 'Too late'] + $form)->assertSessionHas('error');
        $this->assertSame('Survey', $draft->fresh()->name);
    }

    public function test_running_again_copies_everyone_and_what_the_calls_are_for(): void
    {
        $campaign = $this->campaign($this->team, $this->agent($this->team), $this->number($this->team), ['status' => 'completed', 'brief' => 'Remind them.']);
        $this->enroll($campaign, $this->contact($this->team), ['status' => 'completed', 'last_outcome' => 'interested']);
        $this->enroll($campaign, $this->contact($this->team), ['status' => 'exhausted', 'last_outcome' => 'no_answer']);

        $this->post($this->url("campaigns/{$campaign->id}/follow-up"), ['name' => 'Again', 'result' => ''])->assertSessionHas('success');

        $copy = Campaign::withoutGlobalScopes()->where('name', 'Again')->sole();
        $this->assertSame(['draft', 'Remind them.', 2], [$copy->status, $copy->brief, $copy->campaignContacts()->withoutGlobalScopes()->count()]);
    }

    public function test_someone_blocked_can_be_called_again_once_they_agree(): void
    {
        $contact = $this->contact($this->team);
        $this->post($this->url("contacts/{$contact->id}/do-not-call"));

        $this->post($this->url("contacts/{$contact->id}/allow"))->assertSessionHasErrors('agreed');
        $this->assertTrue($contact->fresh()->do_not_call);

        $this->post($this->url("contacts/{$contact->id}/allow"), ['agreed' => true])->assertSessionHas('success');
        $this->assertSame([false, 'granted'], [$contact->fresh()->do_not_call, $contact->fresh()->consent_status]);
        $this->assertSame(0, Suppression::withoutGlobalScopes()->where('phone_e164', $contact->phone_e164)->count());
    }

    public function test_the_command_center_compares_agents(): void
    {
        $agent = $this->agent($this->team);
        $this->pastCall($this->team, ['agent_id' => $agent->id]);
        $this->pastCall($this->team, ['agent_id' => $agent->id, 'outcome' => 'not_interested']);

        $this->get($this->url('insights'))->assertInertia(fn ($page) => $page->where('agentResults.0.name', 'Ada')->where('agentResults.0.successRate', 50)->where('agentResults.0.calls', 2));
    }
}
