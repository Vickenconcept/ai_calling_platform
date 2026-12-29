<?php

namespace Tests\Feature\Calling;

use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AgentEditingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'Ada', 'business_name' => 'Acme', 'use_case' => 'receptionist', 'opening_line' => 'Hi, {{agent_name}} at {{business_name}}.', 'knowledge' => ['Open 9 to 5'], 'qualification_questions' => ['Your name?'], 'personality' => 'friendly'];
    }

    public function test_saving_a_published_agent_updates_what_the_live_agent_says(): void
    {
        [$user, $team] = $this->tenant();
        $agent = $this->agent($team);
        $agent->forceFill(['status' => 'published', 'voice_provider' => 'fake', 'provider_agent_id' => 'fake-agent'])->save();

        $this->actingAs($user)->put("/{$team->slug}/calling/agents/{$agent->id}", $this->form())->assertSessionHas('success');

        $spec = FakeVoiceAgentProvider::$agents[0];
        $this->assertStringContainsString('Open 9 to 5', $spec->prompt);
        $this->assertStringContainsString('Your name?', $spec->prompt);
        $this->assertSame('Hi, Ada at Acme.', $spec->inboundGreeting);
    }

    public function test_saving_a_new_agent_puts_it_live(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post("/{$team->slug}/calling/agents", $this->form())->assertSessionHas('success');

        $this->assertDatabaseHas('agents', ['team_id' => $team->id, 'status' => 'published']);
    }

    public function test_another_workspace_cannot_edit_the_agent(): void
    {
        [, $team] = $this->tenant();
        [$outsider, $otherTeam] = $this->tenant();
        $agent = $this->agent($team);

        $this->actingAs($outsider)->put("/{$otherTeam->slug}/calling/agents/{$agent->id}", $this->form(['name' => 'Hijacked']))->assertNotFound();

        $this->assertNotSame('Hijacked', $agent->refresh()->name);
    }

    public function test_a_voice_can_be_heard_before_it_is_chosen(): void
    {
        config(['calling.providers.voice_agent.signalwire.credentials' => ['api_token' => '', 'project_id' => '', 'space' => '']]);
        [$user, $team] = $this->tenant();
        $profile = collect(config('voice_profiles.profiles'))->first(fn ($p) => ($p['providers']['fake']['voice_id'] ?? null) === 'fake-voice-1')['id'];

        $this->actingAs($user)->getJson("/{$team->slug}/calling/voices/{$profile}/sample")
            ->assertOk()->assertJsonPath('url', 'https://samples.example.test/fake-voice-1.mp3');
        $this->actingAs($user)->getJson("/{$team->slug}/calling/voices/not-a-voice/sample")->assertNotFound();
    }
}
