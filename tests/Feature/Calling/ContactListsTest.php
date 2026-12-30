<?php

namespace Tests\Feature\Calling;

use App\Calling\Campaigns\CampaignAudience;
use App\Calling\Campaigns\ContactImporter;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ContactListsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    /** @return array{0: User, 1: Team} */
    private function workspace(): array
    {
        [$user, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['country' => 'NG']);

        return [$user, $team];
    }

    private function campaignForm(object $team, int $agentId, array $extra = []): array
    {
        return $extra + [
            'name' => 'Follow up', 'agent_id' => $agentId, 'timezone' => 'Africa/Lagos',
            'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00', 'calling_days' => [1, 2, 3],
        ];
    }

    public function test_a_list_name_is_unique_inside_a_workspace_but_other_workspaces_can_reuse_it(): void
    {
        [$user, $team] = $this->workspace();
        [, $other] = $this->workspace();
        ContactList::withoutGlobalScopes()->create(['team_id' => $other->id, 'name' => 'Leads']);

        $this->actingAs($user)->post("/{$team->slug}/calling/lists", ['name' => 'Leads'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/{$team->slug}/calling/lists", ['name' => 'Leads'])->assertSessionHasErrors('name');
        $this->assertSame(1, ContactList::withoutGlobalScopes()->where('team_id', $team->id)->count());
    }

    public function test_a_csv_import_puts_new_and_existing_people_in_a_new_list(): void
    {
        [$user, $team] = $this->workspace();
        $existing = $this->contact($team, ['phone_e164' => '+2348031111111']);
        $csv = "phone,name\n+2348031111111,Ada\n08032222222,Tunde\nnot-a-number,Bad\n";

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/import", [
            'file' => UploadedFile::fake()->createWithContent('leads.csv', $csv), 'new_list' => 'May leads',
        ])->assertSessionHasNoErrors();

        $list = ContactList::withoutGlobalScopes()->where('team_id', $team->id)->where('name', 'May leads')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['+2348031111111', '+2348032222222'],
            $list->contacts()->withoutGlobalScopes()->pluck('phone_e164')->all(),
        );
        $this->assertTrue($existing->lists()->whereKey($list->id)->exists());
    }

    public function test_an_import_cannot_use_another_workspaces_list(): void
    {
        [$user, $team] = $this->workspace();
        [, $other] = $this->workspace();
        $foreign = ContactList::withoutGlobalScopes()->create(['team_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/import", [
            'file' => UploadedFile::fake()->createWithContent('c.csv', "phone\n+2348033333333"), 'list_id' => $foreign->id,
        ])->assertNotFound();
        $this->assertSame(0, Contact::withoutGlobalScopes()->where('team_id', $team->id)->count());
    }

    public function test_a_campaign_calls_only_the_chosen_list_and_leaves_out_people_who_must_not_be_called(): void
    {
        [$user, $team] = $this->workspace();
        $agent = $this->agent($team);
        $inList = $this->contact($team);
        $optedOut = $this->contact($team, ['consent_status' => 'revoked']);
        $blocked = $this->contact($team, ['do_not_call' => true]);
        $outside = $this->contact($team);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$inList->id, $optedOut->id, $blocked->id]);

        $this->actingAs($user)->post("/{$team->slug}/calling/campaigns", $this->campaignForm($team, $agent->id, ['contact_list_ids' => [$list->id]]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $campaign = Campaign::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame([$inList->id], $campaign->campaignContacts()->withoutGlobalScopes()->pluck('contact_id')->all());
        $this->assertNotContains($outside->id, $campaign->campaignContacts()->withoutGlobalScopes()->pluck('contact_id')->all());
    }

    public function test_a_campaign_with_nobody_chosen_starts_empty_instead_of_calling_everyone(): void
    {
        [$user, $team] = $this->workspace();
        $agent = $this->agent($team);
        $this->contact($team);
        $this->contact($team);

        $this->actingAs($user)->post("/{$team->slug}/calling/campaigns", $this->campaignForm($team, $agent->id))->assertSessionHasNoErrors();

        $campaign = Campaign::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame(0, $campaign->campaignContacts()->withoutGlobalScopes()->count());
    }

    public function test_a_campaign_ignores_lists_and_people_from_another_workspace(): void
    {
        [$user, $team] = $this->workspace();
        [, $other] = $this->workspace();
        $agent = $this->agent($team);
        $foreignList = ContactList::withoutGlobalScopes()->create(['team_id' => $other->id, 'name' => 'Theirs']);
        $foreignPerson = $this->contact($other);
        $foreignList->attachContacts([$foreignPerson->id]);

        $this->actingAs($user)->post("/{$team->slug}/calling/campaigns", $this->campaignForm($team, $agent->id, [
            'contact_list_ids' => [$foreignList->id], 'contact_ids' => [$foreignPerson->id],
        ]))->assertSessionHasNoErrors();

        $campaign = Campaign::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame(0, $campaign->campaignContacts()->withoutGlobalScopes()->count());
    }

    public function test_the_preview_counts_who_will_be_called_and_who_is_skipped(): void
    {
        [$user, $team] = $this->workspace();
        $one = $this->contact($team);
        $two = $this->contact($team, ['do_not_call' => true]);
        $single = $this->contact($team);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$one->id, $two->id]);

        $this->actingAs($user)->postJson("/{$team->slug}/calling/campaigns/audience", ['contact_list_ids' => [$list->id], 'contact_ids' => [$single->id, $one->id]])
            ->assertOk()->assertExactJson(['will_call' => 2, 'skipped' => 1, 'elsewhere' => 0]);
    }

    public function test_the_audience_counts_a_person_in_two_lists_once(): void
    {
        [, $team] = $this->workspace();
        $person = $this->contact($team);
        $first = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'A']);
        $second = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'B']);
        $first->attachContacts([$person->id]);
        $second->attachContacts([$person->id]);

        $audience = app(CampaignAudience::class)->resolve([$first->id, $second->id]);

        $this->assertSame([$person->id], $audience['ids']);
    }

    public function test_people_can_be_added_to_a_list_and_deleting_it_keeps_them(): void
    {
        [$user, $team] = $this->workspace();
        $person = $this->contact($team);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);

        $this->actingAs($user)->post("/{$team->slug}/calling/lists/{$list->id}/contacts", ['contact_ids' => [$person->id]])->assertSessionHas('success');
        $this->assertSame(1, $list->contacts()->withoutGlobalScopes()->count());

        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$list->id}")->assertSessionHas('success');
        $this->assertNull(ContactList::withoutGlobalScopes()->find($list->id));
        $this->assertNotNull(Contact::withoutGlobalScopes()->find($person->id));
    }

    public function test_another_workspace_cannot_change_a_list(): void
    {
        [$user, $team] = $this->workspace();
        [, $other] = $this->workspace();
        $foreign = ContactList::withoutGlobalScopes()->create(['team_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($user)->put("/{$team->slug}/calling/lists/{$foreign->id}", ['name' => 'Mine now'])->assertNotFound();
        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$foreign->id}")->assertNotFound();
    }

    public function test_the_contacts_page_opens_on_the_lists_with_counts_and_the_other_view_shows_everyone(): void
    {
        [$user, $team] = $this->workspace();
        $inList = $this->contact($team);
        $this->contact($team);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$inList->id]);

        $this->actingAs($user)->get("/{$team->slug}/calling/contacts")->assertInertia(fn ($page) => $page
            ->component('calling/Contacts')->where('view', 'lists')->where('everyone', 2)
            ->where('lists.total', 1)->where('lists.data.0.contacts_count', 1)->where('contacts', null));

        $this->actingAs($user)->get("/{$team->slug}/calling/contacts?view=people")->assertInertia(fn ($page) => $page
            ->where('view', 'people')->where('contacts.total', 2)->where('lists', null)->has('contacts.data.0.lists'));
    }

    public function test_a_list_opens_to_show_only_the_people_inside_it(): void
    {
        [$user, $team] = $this->workspace();
        $inside = $this->contact($team, ['name' => 'Ngozi']);
        $this->contact($team, ['name' => 'Outsider']);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$inside->id]);

        $this->actingAs($user)->get("/{$team->slug}/calling/lists/{$list->id}")->assertInertia(fn ($page) => $page
            ->component('calling/ContactList')->where('list.name', 'Leads')->where('contacts.total', 1)->where('contacts.data.0.name', 'Ngozi'));
    }

    public function test_the_add_people_search_offers_only_people_not_in_the_list_yet(): void
    {
        [$user, $team] = $this->workspace();
        $inside = $this->contact($team, ['name' => 'Ngozi']);
        $this->contact($team, ['name' => 'Ngozi Two']);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$inside->id]);

        $this->actingAs($user)->getJson("/{$team->slug}/calling/lists/{$list->id}/candidates?q=Ngozi")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ngozi Two');
    }

    public function test_a_person_added_by_hand_or_imported_must_be_given_a_list(): void
    {
        [$user, $team] = $this->workspace();

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts", ['phone' => '+2348031234567'])->assertSessionHasErrors('list_id');
        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/import", ['file' => UploadedFile::fake()->createWithContent('c.csv', "phone\n+2348031234567")])->assertSessionHasErrors('list_id');
        $this->assertSame(0, Contact::withoutGlobalScopes()->where('team_id', $team->id)->count());

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts", ['phone' => '+2348031234567', 'new_list' => 'Friends'])->assertSessionHasNoErrors();
        $this->assertSame(1, Contact::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail()->lists()->count());
    }

    public function test_people_added_without_a_list_by_other_means_wait_in_unsorted(): void
    {
        [, $team] = $this->workspace();

        app(ContactImporter::class)->import($team->id, "phone\n+2348031234567");

        $contact = Contact::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame([ContactList::DEFAULT_NAME], $contact->lists()->withoutGlobalScopes()->pluck('name')->all());
    }

    public function test_taking_someone_out_of_their_only_list_is_refused_but_other_people_are_taken_out(): void
    {
        [$user, $team] = $this->workspace();
        $onlyHere = $this->contact($team);
        $alsoElsewhere = $this->contact($team);
        $leads = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $other = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Other']);
        $leads->attachContacts([$onlyHere->id, $alsoElsewhere->id]);
        $other->attachContacts([$alsoElsewhere->id]);

        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$leads->id}/contacts", ['contact_ids' => [$onlyHere->id, $alsoElsewhere->id]])
            ->assertSessionHas('success');

        $this->assertSame([$onlyHere->id], $leads->contacts()->withoutGlobalScopes()->pluck('contacts.id')->all());
        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$leads->id}/contacts", ['contact_ids' => [$onlyHere->id]])->assertSessionHas('error');
        $this->assertSame(1, $onlyHere->lists()->count());
    }

    public function test_deleting_a_list_moves_people_who_were_only_in_it_to_unsorted(): void
    {
        [$user, $team] = $this->workspace();
        $onlyHere = $this->contact($team);
        $alsoElsewhere = $this->contact($team);
        $leads = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $other = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Other']);
        $leads->attachContacts([$onlyHere->id, $alsoElsewhere->id]);
        $other->attachContacts([$alsoElsewhere->id]);

        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$leads->id}")->assertRedirect()->assertSessionHas('success');

        $this->assertSame([ContactList::DEFAULT_NAME], $onlyHere->lists()->withoutGlobalScopes()->pluck('name')->all());
        $this->assertSame(['Other'], $alsoElsewhere->lists()->withoutGlobalScopes()->pluck('name')->all());
    }

    public function test_the_unsorted_list_keeps_its_name_and_stays_while_it_holds_people(): void
    {
        [$user, $team] = $this->workspace();
        $person = $this->contact($team);
        $unsorted = ContactList::unsorted($team->id);
        $unsorted->attachContacts([$person->id]);

        $this->actingAs($user)->put("/{$team->slug}/calling/lists/{$unsorted->id}", ['name' => 'Mine'])->assertSessionHas('error');
        $this->actingAs($user)->delete("/{$team->slug}/calling/lists/{$unsorted->id}")->assertSessionHas('error');
        $this->assertNotNull(ContactList::withoutGlobalScopes()->find($unsorted->id));
        $this->assertSame(ContactList::DEFAULT_NAME, $unsorted->refresh()->name);
    }

    public function test_the_campaign_picker_gets_lists_a_page_at_a_time_and_only_for_this_workspace(): void
    {
        [$user, $team] = $this->workspace();
        foreach (range(1, 10) as $i) {
            ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => "Batch {$i}"]);
        }
        [, $otherTeam] = $this->workspace();
        ContactList::withoutGlobalScopes()->create(['team_id' => $otherTeam->id, 'name' => 'Batch secret']);

        $this->actingAs($user)->getJson("/{$team->slug}/calling/campaigns/lists")
            ->assertOk()->assertJsonCount(8, 'data')->assertJsonPath('last_page', 2);
        $this->actingAs($user)->getJson("/{$team->slug}/calling/campaigns/lists?q=secret")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_campaign_picker_searches_people_without_loading_everyone(): void
    {
        [$user, $team] = $this->workspace();
        $this->contact($team, ['name' => 'Ngozi']);
        $this->contact($team, ['name' => 'Tunde']);

        $this->actingAs($user)->getJson("/{$team->slug}/calling/campaigns/people?q=Ngozi")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ngozi');
    }
}
