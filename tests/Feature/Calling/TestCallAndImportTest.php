<?php

namespace Tests\Feature\Calling;

use App\Calling\Campaigns\ContactImporter;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Support\PlatformSettings;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TestCallAndImportTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function ready(): array
    {
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $this->number($team);
        $this->grantCredit($team);
        CallingSetting::forTeam($team->id)->update(['country' => 'NG']);

        return [$user, $team, $agent];
    }

    public function test_a_test_call_needs_a_confirmed_own_number(): void
    {
        [$user, $team, $agent] = $this->ready();

        $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call")->assertSessionHas('error');
        $this->assertDatabaseCount('calls', 0);

        // Saved but not confirmed: still refused.
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567']);
        $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call")->assertSessionHas('error');
        $this->assertDatabaseCount('calls', 0);
    }

    public function test_a_test_call_rings_only_the_owners_number_and_ignores_any_destination_in_the_request(): void
    {
        [$user, $team, $agent] = $this->ready();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567', 'confirm_test_number' => true])->assertSessionHas('success');

        $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call", ['to' => '+2348099999999', 'to_number' => '+2348099999999', 'phone' => '+2348099999999'])
            ->assertSessionHas('success');

        $call = Call::withoutGlobalScopes()->first();
        $this->assertTrue($call->is_test);
        $this->assertSame('+2348031234567', $call->to_number);
        $this->assertCount(1, FakeVoiceAgentProvider::$calls);
        $this->assertSame('+2348031234567', FakeVoiceAgentProvider::$calls[0]->to);
        $this->assertTrue(FakeVoiceAgentProvider::$calls[0]->metadata['test']);
    }

    public function test_the_test_window_saves_a_confirmed_number_calls_it_and_follows_the_call_to_the_end(): void
    {
        [$user, $team, $agent] = $this->ready();
        $url = "/{$team->slug}/calling/agents/{$agent->id}/test-call";

        $this->actingAs($user)->postJson($url, ['test_number' => '08031234567'])->assertJsonValidationErrors('confirm_test_number');
        $this->assertDatabaseCount('calls', 0);

        $id = $this->actingAs($user)->postJson($url, ['test_number' => '08031234567', 'confirm_test_number' => true])->assertOk()->json('id');

        $this->actingAs($user)->getJson("/{$team->slug}/calling/test-calls/{$id}")
            ->assertOk()->assertJson(['to_number' => '+2348031234567', 'status' => 'completed', 'summary' => 'Sandbox call summary.']);

        [$outsider, $otherTeam] = $this->tenant();
        $this->actingAs($outsider)->getJson("/{$otherTeam->slug}/calling/test-calls/{$id}")->assertNotFound();
    }

    public function test_changing_the_test_number_requires_confirming_again(): void
    {
        [$user, $team] = $this->ready();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567', 'confirm_test_number' => true]);
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08039999999']);

        $this->assertNull(CallingSetting::forTeam($team->id)->test_number_confirmed_at);
    }

    public function test_test_calls_respect_the_kill_switch_and_hourly_limit(): void
    {
        [$user, $team, $agent] = $this->ready();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567', 'confirm_test_number' => true, 'kill_switch' => true]);
        $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call")->assertSessionHas('error');
        $this->assertDatabaseCount('calls', 0);

        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['kill_switch' => false]);
        for ($i = 0; $i < 7; $i++) {
            $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call");
        }
        $this->assertSame(5, Call::withoutGlobalScopes()->count());
    }

    public function test_the_window_is_told_how_many_test_calls_are_left_and_when_one_frees_up(): void
    {
        $this->freezeTime();
        [$user, $team, $agent] = $this->ready();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567', 'confirm_test_number' => true]);
        $url = "/{$team->slug}/calling/test-allowance";

        $this->actingAs($user)->getJson($url)->assertExactJson(['limit' => 5, 'left' => 5, 'retry_after' => 0, 'running' => null]);

        foreach (range(1, 5) as $i) {
            $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call");
            $this->travel(1)->minutes();
        }

        // The first was placed five minutes ago, so it frees up in fifty-five.
        $this->actingAs($user)->getJson($url)->assertJson(['limit' => 5, 'left' => 0, 'retry_after' => 3300]);
        $this->travel(3300)->seconds();
        $this->actingAs($user)->getJson($url)->assertJson(['left' => 1, 'retry_after' => 0]);
    }

    public function test_a_call_still_going_is_handed_back_to_a_reopened_window(): void
    {
        Queue::fake(); // the call stays waiting to be placed
        $this->freezeTime();
        [$user, $team, $agent] = $this->ready();
        $id = $this->actingAs($user)->postJson("/{$team->slug}/calling/agents/{$agent->id}/test-call", ['test_number' => '08031234567', 'confirm_test_number' => true])->json('id');
        $url = "/{$team->slug}/calling/test-allowance";
        $this->travel(20)->seconds();

        $this->getJson($url)->assertJson(['running' => ['id' => $id, 'agent_id' => $agent->id, 'status' => 'queued', 'seconds' => 20]]);

        [$outsider, $otherTeam] = $this->tenant();
        $this->actingAs($outsider)->getJson("/{$otherTeam->slug}/calling/test-allowance")->assertJson(['running' => null]);

        Call::withoutGlobalScopes()->whereKey($id)->update(['status' => 'completed']);
        $this->actingAs($user)->getJson($url)->assertJson(['running' => null]);
    }

    public function test_the_admin_can_change_how_many_test_calls_an_hour_are_allowed(): void
    {
        [$user, $team, $agent] = $this->ready();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['test_number' => '08031234567', 'confirm_test_number' => true]);
        PlatformSettings::save(['test_calls_per_hour' => 2]);

        foreach (range(1, 4) as $i) {
            $this->actingAs($user)->post("/{$team->slug}/calling/agents/{$agent->id}/test-call");
        }

        $this->assertSame(2, Call::withoutGlobalScopes()->count());
        $this->actingAs($user)->getJson("/{$team->slug}/calling/test-allowance")->assertJson(['limit' => 2, 'left' => 0]);
    }

    public function test_csv_import_normalises_numbers_records_consent_and_flags_bad_rows(): void
    {
        [$user, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['country' => 'NG']);
        $csv = "phone,name,company,consent,language\n"
            ."0803 123 4567,Tunde,Acme,yes,yo\n"
            ."+2348059876543,Ngozi,,no,\n"
            ."12345,Bad Row,,,\n"
            ."08031234567,Tunde Again,Acme,,\n";

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/import", ['file' => UploadedFile::fake()->createWithContent('c.csv', $csv), 'new_list' => 'Imported'])->assertSessionHas('success');

        $tunde = Contact::withoutGlobalScopes()->where('phone_e164', '+2348031234567')->first();
        $ngozi = Contact::withoutGlobalScopes()->where('phone_e164', '+2348059876543')->first();
        $this->assertSame(2, Contact::withoutGlobalScopes()->count());
        $this->assertSame(['Tunde Again', 'granted', 'yo', 'NG'], [$tunde->name, $tunde->consent_status, $tunde->preferred_language, $tunde->country]);
        $this->assertSame(['revoked', true], [$ngozi->consent_status, $ngozi->do_not_call]);
        $this->assertDatabaseHas('suppressions', ['team_id' => $team->id, 'phone_e164' => '+2348059876543']);
        $this->assertDatabaseCount('consent_events', 2);
    }

    public function test_a_csv_without_a_phone_column_is_rejected(): void
    {
        $result = app(ContactImporter::class)->import($this->tenant()[1]->id, "name\nTunde");

        $this->assertSame(0, $result['created']);
        $this->assertNotEmpty($result['errors']);
    }

    public function test_every_module_page_renders_for_a_member_and_is_forbidden_to_others(): void
    {
        [$user, $team] = $this->tenant();
        [$outsider] = $this->tenant();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'idempotency_key' => 'p', 'to_number' => '+2348030000001', 'status' => 'completed']);

        $pages = [
            'dashboard' => 'Dashboard', 'calling/agents' => 'calling/Agents', 'calling/numbers' => 'calling/PhoneNumbers',
            'calling/contacts' => 'calling/Contacts', 'calling/campaigns' => 'calling/Campaigns', 'calling/live' => 'calling/LiveCalls',
            'calling/calls' => 'calling/CallHistory', "calling/calls/{$call->id}" => 'calling/CallDetail',
            'calling/integrations' => 'calling/Integrations', 'calling/billing' => 'calling/Billing',
        ];
        foreach ($pages as $path => $component) {
            $this->actingAs($user)->get("/{$team->slug}/{$path}")->assertOk()->assertInertia(fn ($p) => $p->component($component));
            $this->actingAs($outsider)->get("/{$team->slug}/{$path}")->assertForbidden();
        }
        auth()->logout();
        $this->get("/{$team->slug}/calling/agents")->assertRedirect(route('login'));
    }

    public function test_integration_credentials_are_never_sent_to_the_browser(): void
    {
        [$user, $team] = $this->tenant();
        $this->actingAs($user)->put("/admin/services/{$team->id}/voice_agent/retell", [])->assertNotFound();
        $this->actingAs($user)->get("/{$team->slug}/calling/integrations")->assertInertia(fn ($page) => $page->missing('voiceProviders')->missing('telephonyProviders'));
        config(['app.admin_email' => $user->email]);

        $this->actingAs($user)->put("/admin/services/{$team->id}/voice_agent/retell", ['mode' => 'byo', 'enabled' => true, 'is_default' => true, 'credentials' => ['api_key' => 'super-secret-key']])->assertSessionHas('success');

        $response = $this->actingAs($user)->get("/admin/services?workspace={$team->id}");

        $response->assertOk();
        $this->assertStringNotContainsString('super-secret-key', $response->getContent());
        $response->assertInertia(fn ($p) => $p->where('voiceProviders.0.has_credentials', true)->where('voiceProviders.0.mode', 'byo'));
    }

    public function test_a_test_call_can_use_a_chosen_line_and_practise_on_a_contact_without_changing_them(): void
    {
        Queue::fake();
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $this->grantCredit($team);
        $this->number($team);
        $second = $this->number($team, ['e164' => '+14155550122']);
        $contact = $this->contact($team);

        $this->actingAs($user)->postJson("/{$team->slug}/calling/agents/{$agent->id}/test-call", [
            'test_number' => '+14155550111', 'confirm_test_number' => true,
            'phone_number_id' => $second->id, 'contact_id' => $contact->id,
        ])->assertOk();

        $call = Call::withoutGlobalScopes()->where('team_id', $team->id)->sole();
        $this->assertSame($second->e164, $call->from_number);
        $this->assertSame('+14155550111', $call->to_number);
        $this->assertSame($contact->id, $call->practice_contact_id);
        $this->assertNull($call->contact_id);
    }
}
