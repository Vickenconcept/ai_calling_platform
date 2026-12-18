<?php

namespace Tests\Feature\Api;

use App\Calling\Support\ApiReference;
use App\Enums\TeamRole;
use App\Models\ApiToken;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ApiKeyTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function plainKey(User $user, Team $team, bool $readOnly = false): string
    {
        return ApiToken::issueKey($user, $team, 'Website', $readOnly);
    }

    public function test_a_key_opens_its_own_workspace_and_only_its_hash_is_kept(): void
    {
        [$user, $team] = $this->tenant();
        $this->agent($team);
        $plain = $this->plainKey($user, $team);

        $this->withToken($plain)->getJson("/api/v1/workspaces/{$team->slug}/agents")->assertOk()->assertJsonPath('data.0.name', 'Ada');

        $this->assertDatabaseMissing('api_tokens', ['token' => $plain]);
        $this->assertDatabaseHas('api_tokens', ['token' => hash('sha256', $plain), 'team_id' => $team->id, 'hint' => substr($plain, -4)]);
        $this->assertNotNull(ApiToken::query()->keys()->first()->last_used_at);
    }

    public function test_a_key_does_not_expire_but_a_device_sign_in_does(): void
    {
        [$user, $team] = $this->tenant();
        $plain = $this->plainKey($user, $team);
        $device = ApiToken::issue($user, 'Phone');

        $this->travel(2)->years();

        $this->withToken($plain)->getJson("/api/v1/workspaces/{$team->slug}/agents")->assertOk();
        $this->assertNull(ApiToken::findValid($device));
    }

    public function test_a_read_only_key_can_fetch_but_not_change(): void
    {
        [$user, $team] = $this->tenant();
        $plain = $this->plainKey($user, $team, readOnly: true);
        $url = "/api/v1/workspaces/{$team->slug}/agents";

        $this->withToken($plain)->getJson($url)->assertOk();
        $this->withToken($plain)->postJson($url, ['name' => 'Ada', 'business_name' => 'Acme', 'use_case' => 'lead_qualifier'])
            ->assertForbidden()->assertJsonPath('message', 'This API key is read-only.');
    }

    public function test_a_key_stays_in_its_own_workspace_even_when_its_owner_belongs_to_others(): void
    {
        [$user, $team] = $this->tenant();
        $other = Team::factory()->create();
        $other->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $plain = $this->plainKey($user, $team);

        $this->withToken($plain)->getJson("/api/v1/workspaces/{$other->slug}/agents")->assertForbidden();
        $this->withToken($plain)->getJson("/api/v1/workspaces/{$team->slug}/agents")->assertOk();
    }

    public function test_a_key_cannot_sign_itself_out_and_a_removed_key_stops_working(): void
    {
        [$user, $team] = $this->tenant();
        $plain = $this->plainKey($user, $team);

        $this->withToken($plain)->postJson('/api/v1/auth/logout')->assertForbidden();

        $id = ApiToken::query()->keys()->value('id');
        $this->actingAs($user)->delete("/{$team->slug}/calling/developers/keys/{$id}")->assertRedirect();
        $this->app['auth']->forgetGuards();

        $this->withToken($plain)->getJson("/api/v1/workspaces/{$team->slug}/agents")->assertUnauthorized();
    }

    public function test_only_an_owner_or_admin_makes_or_removes_keys_and_only_their_own_workspace_s(): void
    {
        [$owner, $team] = $this->tenant();
        $member = User::factory()->create();
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $plain = $this->plainKey($owner, $team);
        $id = ApiToken::query()->keys()->value('id');

        $this->actingAs($member)->post("/{$team->slug}/calling/developers/keys", ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($member)->delete("/{$team->slug}/calling/developers/keys/{$id}")->assertForbidden();

        [$stranger, $strangerTeam] = $this->tenant();
        $this->actingAs($stranger)->delete("/{$strangerTeam->slug}/calling/developers/keys/{$id}")->assertNotFound();
        $this->assertNotNull(ApiToken::findValid($plain));
    }

    public function test_a_page_shows_the_new_key_once_and_a_workspace_is_capped_at_ten(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post("/{$team->slug}/calling/developers/keys", ['name' => 'Website'])->assertRedirect()->assertSessionHas('api_key');
        $shown = session('api_key');
        $this->assertStringStartsWith('acp_', $shown);
        $this->assertNotNull(ApiToken::findValid($shown));
        $this->assertSame(1, ApiToken::query()->keys()->count());

        $this->actingAs($user)->get("/{$team->slug}/calling/developers")->assertOk()
            ->assertInertia(fn ($page) => $page->component('calling/Developers')->has('keys', 1)->where('keys.0.name', 'Website')->missing('keys.0.token'));

        foreach (range(2, 10) as $n) {
            $this->plainKey($user, $team);
        }
        $this->actingAs($user)->post("/{$team->slug}/calling/developers/keys", ['name' => 'Eleventh'])->assertSessionHasErrors('name');
        $this->assertSame(10, ApiToken::query()->keys()->count());
    }

    public function test_every_documented_endpoint_exists(): void
    {
        foreach (ApiReference::groups() as $group) {
            foreach ($group['endpoints'] as $endpoint) {
                $route = Route::getRoutes()->getByName($endpoint['route']);

                $this->assertNotNull($route, "{$endpoint['route']} is documented but not served.");
                $this->assertContains($endpoint['method'], $route->methods(), "{$endpoint['route']} is not a {$endpoint['method']}.");
                $this->assertSame('api/v1/workspaces/{current_team}/'.$endpoint['path'], $route->uri(), "{$endpoint['route']} is served at a different address.");
            }
        }
    }
}
