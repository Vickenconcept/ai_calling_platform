<?php

namespace Tests\Feature\Mobile;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesThePhoneApp;
use Tests\TestCase;

class CampaignsAndContactsTest extends TestCase
{
    use RefreshDatabase, UsesThePhoneApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        config(['calling.billing.allow_negative_balance' => false]);
    }

    /** @param  list<Contact>  $contacts */
    private function contactList(Team $team, array $contacts = [], string $name = 'Leads'): ContactList
    {
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => $name]);
        $list->attachContacts(array_map(fn (Contact $c) => $c->id, $contacts));

        return $list;
    }

    public function test_a_campaign_goes_from_a_half_finished_draft_to_calling(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $agent = $this->agent($team);
        $gone = $this->contact($team);
        $gone->update(['do_not_call' => true]);
        $list = $this->contactList($team, [$this->contact($team), $gone]);
        $options = $this->getJson($this->at($team, 'campaign-options'))->assertOk()->assertJsonCount(4, 'goals')->assertJsonPath('agents.0.id', (string) $agent->id)->json();

        $id = $this->postJson($this->at($team, 'campaigns'), ['setup' => ['goalId' => 'followup', 'brief' => '', 'name' => '', 'agentId' => null, 'listId' => null, 'hoursId' => null, 'days' => [], 'attemptsId' => null]])
            ->assertCreated()->assertJsonPath('status', 'draft')->assertJsonPath('name', 'Untitled campaign')->assertJsonPath('agent', null)->assertJsonPath('setup.goalId', 'followup')->json('id');
        $url = $this->at($team, "campaigns/{$id}");
        $fields = $this->postJson("{$url}/launch", ['consentConfirmed' => true])->assertUnprocessable()->json('error.fields');
        $this->assertEqualsCanonicalizing(['setup.agentId', 'setup.hoursId', 'setup.days', 'setup.listId'], array_keys($fields));

        $setup = ['brief' => 'Offer a visit.', 'name' => 'January', 'agentId' => (string) $agent->id, 'listId' => (string) $list->id, 'hoursId' => $options['hours'][1]['id'], 'days' => ['Mon', 'Wed'], 'attemptsId' => $options['attempts'][0]['id']];
        $this->patchJson($url, ['setup' => $setup])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('setup.listId', (string) $list->id)->assertJsonPath('setup.days', ['Mon', 'Wed']);
        $this->getJson($this->at($team, 'campaigns'))->assertJsonPath('hasDrafts', true);

        $this->postJson("{$url}/launch", ['consentConfirmed' => false])->assertUnprocessable();
        $this->postJson("{$url}/launch", ['consentConfirmed' => true])->assertStatus(402)->assertJsonPath('error.code', 'insufficient_credit');
        $this->grantCredit($team);
        $list->attachContacts([$this->contact($team)->id]); // joined after the draft was saved
        $this->postJson("{$url}/launch", ['consentConfirmed' => true])->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('total', 2);

        $campaign = Campaign::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(['running', 'Offer a visit.', [1, 3], $user->id], [$campaign->status, $campaign->brief, $campaign->calling_days, $campaign->consent_confirmed_by]);
        $this->assertStringStartsWith('10:00', $campaign->calling_hours_start);

        $this->postJson("{$url}/launch", ['consentConfirmed' => true])->assertConflict()->assertJsonPath('error.code', 'invalid_state');
        $this->patchJson($url, ['setup' => $setup])->assertConflict();
        $this->postJson("{$url}/resume")->assertConflict();
        $this->postJson("{$url}/pause")->assertOk()->assertJsonPath('status', 'paused');
        $this->getJson($this->at($team, 'campaigns?status=paused&search=jan'))->assertJsonCount(1, 'items');
        $this->getJson($this->at($team, 'campaigns?status=active'))->assertJsonCount(0, 'items');
        $this->postJson("{$url}/resume")->assertOk()->assertJsonPath('status', 'active');
    }

    public function test_a_campaign_cannot_use_another_workspaces_agent_or_list(): void
    {
        [$user, $team] = $this->tenant();
        [, $other] = $this->tenant();
        $this->agent($team);
        $this->signInOnPhone($user);

        $this->postJson($this->at($team, 'campaigns'), ['setup' => ['agentId' => (string) $this->agent($other)->id]])->assertUnprocessable();
        $this->postJson($this->at($team, 'campaigns'), ['setup' => ['listId' => (string) $this->contactList($other)->id]])->assertUnprocessable();
        $this->postJson($this->at($team, 'campaigns/estimate'), ['listId' => (string) $this->contactList($other, [], 'Other')->id])->assertUnprocessable();
        $this->assertSame(0, Campaign::withoutGlobalScopes()->count());
    }

    public function test_the_estimate_says_what_is_missing(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        config(['calling.billing.price_cents_per_minute' => 20, 'calling.mobile.estimated_minutes' => 2]);
        $list = $this->contactList($team, [$this->contact($team), $this->contact($team), $this->contact($team)]);
        $this->grantCredit($team, 100);

        $this->postJson($this->at($team, 'campaigns/estimate'), ['listId' => (string) $list->id])->assertOk()
            ->assertJsonPath('contacts', 3)->assertJsonPath('cost.amount', 120)->assertJsonPath('credit.amount', 100)->assertJsonPath('shortfall.amount', 20);
        $this->grantCredit($team, 20);
        $this->postJson($this->at($team, 'campaigns/estimate'), ['listId' => (string) $list->id])->assertJsonPath('shortfall', null);
    }

    public function test_people_are_added_once_and_never_when_they_said_no(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $known = $this->contact($team, ['name' => 'David', 'phone_e164' => '+2348052223344']);
        Suppression::withoutGlobalScopes()->create(['team_id' => $team->id, 'phone_e164' => '+2348093334444', 'reason' => 'opted_out', 'source' => 'call']);
        $add = fn (array $people, array $more = []) => $this->postJson($this->at($team, 'contacts'), $more + [
            'contacts' => $people, 'listId' => null, 'newListName' => 'Phone contacts', 'source' => 'phone_import', 'consentConfirmed' => true,
        ]);

        $answer = $add([
            ['name' => 'Zainab Musa', 'phone' => '0809 111 2222'], ['name' => 'Again', 'phone' => '+2348091112222'], ['name' => 'Peter', 'phone' => '+2348093334444'],
            ['name' => 'David', 'phone' => '+2348052223344'], ['name' => 'Odd', 'phone' => '12'],
        ])->assertCreated()->assertJsonCount(1, 'added')->assertJsonPath('added.0.phone', '+2348091112222')->assertJsonPath('added.0.blocked', null)
            ->assertJsonPath('list.name', 'Phone contacts')->assertJsonPath('list.contacts', 1);
        $this->assertNotNull($answer->json('added.0.consentOn'));
        $this->assertEqualsCanonicalizing(['already_added', 'on_do_not_call', 'already_added', 'invalid_phone'], array_column($answer->json('skipped'), 'reason'));
        $this->assertStringContainsString($user->email, Contact::withoutGlobalScopes()->where('phone_e164', '+2348091112222')->value('consent_evidence'));

        $add([['name' => 'D', 'phone' => '+2348052223344']], ['source' => 'manual'])->assertConflict()->assertJsonPath('error.code', 'phone_exists')
            ->assertJsonPath('error.details', ['contactId' => (string) $known->id, 'name' => 'David', 'blocked' => false]);
        $add([['name' => 'E', 'phone' => '+2348090000001']], ['consentConfirmed' => false])->assertUnprocessable();
        $add([['name' => 'E', 'phone' => '+2348090000001']], ['newListName' => 'phone contacts'])->assertCreated();
        $this->getJson($this->at($team, 'contacts/phones'))->assertOk()->assertJsonCount(3, 'added')->assertJsonPath('blocked', ['+2348093334444']);
    }

    public function test_blocking_moving_and_removing_someone(): void
    {
        [$user, $team] = $this->tenant();
        $this->signInOnPhone($user);
        $contact = $this->contact($team, ['name' => 'Ibrahim Bello']);
        $leads = $this->contactList($team, [$contact]);
        $reminders = $this->contactList($team, [], 'Reminders');
        $url = $this->at($team, "contacts/{$contact->id}");

        $this->patchJson($url, ['listId' => (string) $reminders->id])->assertOk()->assertJsonPath('listId', (string) $reminders->id);
        $this->assertSame(0, $leads->contacts()->count());
        $this->postJson("{$url}/block", ['reason' => 'asked_to_stop'])->assertOk()->assertJsonPath('blocked.reason', 'Asked us to stop');
        $this->getJson($this->at($team, 'lists'))->assertJsonPath('items.1.contacts', 0);
        $this->getJson($this->at($team, 'contacts?blocked=true&search=ibra'))->assertJsonPath('total', 1);
        $this->getJson($this->at($team, "contacts?listId={$reminders->id}"))->assertJsonPath('total', 0);

        $this->postJson("{$url}/allow", [])->assertUnprocessable();
        $this->postJson("{$url}/allow", ['consentConfirmed' => true])->assertOk()->assertJsonPath('blocked', null);
        $this->postJson("{$url}/block", ['reason' => 'team'])->assertJsonPath('blocked.reason', 'Blocked by your team');

        $call = $this->pastCall($team, ['contact_id' => $contact->id, 'status' => 'in_progress']);
        $this->deleteJson($url)->assertConflict();
        $call->update(['status' => 'completed']);
        $this->deleteJson($url)->assertNoContent();
        $this->assertModelMissing($contact);
        $this->assertModelExists($call);
        $this->assertDatabaseHas('suppressions', ['team_id' => $team->id, 'phone_e164' => $contact->phone_e164]);
    }

    public function test_the_website_does_not_start_a_draft_without_a_chosen_agent(): void
    {
        [$user, $team] = $this->tenant();
        $campaign = $this->campaign($team, $this->agent($team), $this->number($team), ['status' => 'draft', 'setup' => ['agentId' => null]]);
        $this->enroll($campaign, $this->contact($team));

        $this->actingAs($user)->post(route('calling.campaigns.start', ['current_team' => $team->slug, 'campaign' => $campaign->id]))->assertSessionHas('error');
        $this->assertSame('draft', $campaign->refresh()->status);
    }
}
