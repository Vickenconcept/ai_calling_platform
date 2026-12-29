<?php

namespace Tests\Feature\Calling;

use App\Models\Appointment;
use App\Models\Call;
use App\Models\CallInsight;
use App\Models\Campaign;
use App\Models\ContactList;
use App\Models\SystemFailure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/** Opens the pages with a few rows and then with many: the number of questions to the database must not grow. */
class PageQueryCountTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private int $made = 0;

    public function test_pages_ask_the_database_the_same_number_of_times_however_much_there_is(): void
    {
        $this->setUpTenants();
        config(['inertia.ssr.enabled' => false, 'app.admin_email' => 'boss@example.com', 'calling.default_voice_provider' => 'fake', 'calling.default_telephony_provider' => 'fake']);
        [$user, $team] = $this->tenant();
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $admin->currentTeam->members()->attach($user, ['role' => 'member']);
        $this->rows($team, $user, 2);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'test'])->json('token');

        $list = ContactList::withoutGlobalScopes()->where('team_id', $team->id)->firstOrFail()->id;
        $campaign = DB::table('campaigns')->where('team_id', $team->id)->value('id');
        $mine = ['dashboard', 'calling/agents', 'calling/appointments', 'calling/billing', 'calling/calls', "calling/campaigns/{$campaign}", 'calling/campaigns', 'calling/contacts', 'calling/insights', "calling/lists/{$list}", 'calling/live', 'calling/numbers'];
        $api = ['agents', 'appointments', 'calls', 'calls/live', 'campaigns', 'contacts', 'lists', 'numbers', 'dashboard', 'billing'];
        $pages = [
            ...array_map(fn ($p) => [$user, "/{$team->slug}/{$p}", null], $mine),
            ...array_map(fn ($p) => [null, "/api/v1/workspaces/{$team->slug}/{$p}", $token], $api),
            ...array_map(fn ($p) => [$admin, "/admin{$p}", null], ['', '/guide', '/analysis', '/calls', '/errors', '/numbers', '/services', '/users']),
        ];

        $before = array_map($this->questions(...), $pages);
        $this->rows($team, $user, 10);
        $after = array_map($this->questions(...), $pages);

        $grew = [];
        foreach ($pages as $i => [, $url]) {
            // A little room for parts that only show once there is something to show.
            if ($after[$i] > $before[$i] + 3) {
                $grew[] = "{$url}: {$before[$i]} then {$after[$i]}";
            }
        }
        $this->assertSame([], $grew);
    }

    /** @param  array{0: ?User, 1: string, 2: ?string}  $page */
    private function questions(array $page): int
    {
        [$user, $url, $token] = $page;
        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $token ? $this->withToken($token)->getJson($url) : $this->actingAs($user->fresh())->get($url);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertOk();

        return $count;
    }

    private function rows($team, User $user, int $howMany): void
    {
        for ($i = 0; $i < $howMany; $i++) {
            $n = ++$this->made;
            $agent = $this->agent($team, ['name' => "Agent {$n}"]);
            $number = $this->number($team, ['e164' => '+23480111'.str_pad((string) $n, 5, '0', STR_PAD_LEFT)]);
            $campaign = $this->campaign($team, $agent, $number, ['name' => "Campaign {$n}"]);
            $contact = $this->contact($team);
            $cc = $this->enroll($campaign, $contact);
            $first = $n === 1 ? $cc : $this->enroll(Campaign::withoutGlobalScopes()->where('team_id', $team->id)->oldest('id')->first(), $contact);
            $list = ContactList::withoutGlobalScopes()->create(['team_id' => $team->id, 'name' => "List {$n}"]);
            $list->contacts()->withoutGlobalScopes()->attach($contact->id);
            ContactList::withoutGlobalScopes()->where('team_id', $team->id)->oldest('id')->first()->contacts()->withoutGlobalScopes()->syncWithoutDetaching([$contact->id]);
            foreach (['completed', 'in_progress'] as $status) {
                $call = Call::withoutGlobalScopes()->create([
                    'team_id' => $team->id, 'campaign_id' => $campaign->id, 'campaign_contact_id' => $first->id, 'contact_id' => $contact->id, 'agent_id' => $agent->id,
                    'from_number' => $number->e164, 'to_number' => $contact->phone_e164, 'idempotency_key' => "k-{$n}-{$status}", 'status' => $status,
                    'outcome' => $status === 'completed' ? 'interested' : null, 'duration_seconds' => 60, 'analysed_at' => now(),
                ]);
            }
            CallInsight::withoutGlobalScopes()->create(['team_id' => $team->id, 'call_id' => $call->id, 'kind' => 'complaint', 'topic' => "topic {$n}", 'detail' => 'Waited', 'quote' => 'I waited', 'occurred_at' => now(), 'severity' => 'low']);
            Appointment::withoutGlobalScopes()->create(['team_id' => $team->id, 'call_id' => $call->id, 'name' => 'A', 'phone' => $contact->phone_e164, 'purpose' => 'Visit', 'starts_at' => now()->addDay(), 'has_time' => true]);
            $failure = SystemFailure::factory()->create();
            $failure->hits()->create(['team_id' => $team->id, 'user_id' => $user->id, 'action' => 'Placing a call', 'message' => 'x']);
            User::factory()->create()->currentTeam->members()->attach($user, ['role' => 'member']);
        }
    }
}
