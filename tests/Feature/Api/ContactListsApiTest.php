<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ContactListsApiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function url(User $user, string $path): string
    {
        $this->withToken(ApiToken::issue($user, 'Server'));

        return "/api/v1/workspaces/{$user->currentTeam->slug}/{$path}";
    }

    public function test_lists_are_made_filled_and_shown_with_their_counts(): void
    {
        [$user, $team] = $this->tenant();
        $person = $this->contact($team);

        $id = $this->postJson($this->url($user, 'lists'), ['name' => 'May leads'])->assertCreated()->json('data.id');
        $this->postJson($this->url($user, 'lists'), ['name' => 'May leads'])->assertUnprocessable();
        $this->postJson($this->url($user, "lists/{$id}/contacts"), ['contact_ids' => [$person->id, 999999]])->assertOk()->assertJson(['added' => 1]);

        $this->getJson($this->url($user, 'lists'))->assertOk()->assertJsonPath('data.0.name', 'May leads')->assertJsonPath('data.0.contacts_count', 1);
    }

    public function test_a_list_of_another_workspace_cannot_be_filled(): void
    {
        [$user] = $this->tenant();
        [, $other] = $this->tenant();
        $foreign = ContactList::withoutGlobalScopes()->create(['team_id' => $other->id, 'name' => 'Theirs']);

        $this->postJson($this->url($user, "lists/{$foreign->id}/contacts"), ['contact_ids' => []])->assertNotFound();
    }

    public function test_an_import_can_put_everyone_in_a_new_list(): void
    {
        [$user, $team] = $this->tenant();

        $this->post($this->url($user, 'contacts/import'), [
            'file' => UploadedFile::fake()->createWithContent('c.csv', "phone\n+2348031234567\n+2348037654321"), 'new_list' => 'From file',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('created', 2);

        $list = ContactList::withoutGlobalScopes()->where('team_id', $team->id)->where('name', 'From file')->firstOrFail();
        $this->assertSame(2, $list->contacts()->withoutGlobalScopes()->count());
    }

    public function test_a_campaign_is_created_from_lists_and_takes_the_account_limits(): void
    {
        config(['calling.defaults.max_concurrent' => 2]);
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $inList = $this->contact($team);
        $this->contact($team);
        $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => 'Leads']);
        $list->attachContacts([$inList->id]);

        $this->postJson($this->url($user, 'campaigns'), [
            'name' => 'Follow up', 'agent_id' => $agent->id, 'timezone' => 'Africa/Lagos', 'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00',
            'calling_days' => [1, 2], 'contact_list_ids' => [$list->id], 'max_concurrent' => 50,
        ])->assertCreated()->assertJsonPath('data.max_concurrent', 2);

        $campaign = Campaign::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame([$inList->id], $campaign->campaignContacts()->withoutGlobalScopes()->pluck('contact_id')->all());
    }

    public function test_a_contact_added_by_the_api_without_a_list_waits_in_unsorted(): void
    {
        [$user, $team] = $this->tenant();

        $this->postJson($this->url($user, 'contacts'), ['phone' => '+2348031234567'])->assertCreated();

        $contact = Contact::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail();
        $this->assertSame([ContactList::DEFAULT_NAME], $contact->lists()->withoutGlobalScopes()->pluck('name')->all());
    }
}
