<?php

namespace Tests\Concerns;

use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\UsageEntry;
use App\Models\User;

trait CreatesTenants
{
    protected function setUpTenants(): void
    {
        FakeVoiceAgentProvider::reset();
        FakeTelephonyProvider::reset();
        app(TenantContext::class)->set(null);
    }

    /** @return array{0: User, 1: Team} */
    protected function tenant(): array
    {
        $user = User::factory()->create();

        return [$user, $user->currentTeam];
    }

    protected function agent(Team $team, array $attrs = []): Agent
    {
        return Agent::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'name' => 'Ada', 'business_name' => 'Acme', 'status' => 'published', 'version' => 1,
            'voice_provider' => 'fake', 'provider_agent_id' => 'fake-agent-1', 'voice_profile_id' => 'ng-english-female',
        ]);
    }

    protected function number(Team $team, array $attrs = []): PhoneNumber
    {
        return PhoneNumber::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'e164' => '+2348011112222', 'telephony_provider' => 'fake', 'status' => 'active',
        ]);
    }

    protected function contact(Team $team, array $attrs = []): Contact
    {
        static $n = 0;
        $n++;

        return Contact::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'name' => "Contact {$n}", 'phone_e164' => '+23480300'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
        ]);
    }

    protected function campaign(Team $team, Agent $agent, PhoneNumber $number, array $attrs = []): Campaign
    {
        return Campaign::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'agent_id' => $agent->id, 'phone_number_id' => $number->id, 'name' => 'Test campaign',
            'status' => 'running', 'timezone' => 'Africa/Lagos', 'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00',
            'calling_days' => [1, 2, 3, 4, 5], 'max_concurrent' => 5, 'daily_call_limit' => 100, 'calls_per_minute' => 50,
            'max_attempts' => 2, 'retry_interval_minutes' => 60, 'retry_backoff_multiplier' => 2,
        ]);
    }

    protected function enroll(Campaign $campaign, Contact $contact, array $attrs = []): CampaignContact
    {
        return CampaignContact::withoutGlobalScopes()->create($attrs + ['team_id' => $campaign->team_id, 'campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
    }

    protected function grantCredit(Team $team, int $cents = 10000): void
    {
        UsageEntry::withoutGlobalScopes()->create(['team_id' => $team->id, 'type' => 'credit_grant', 'amount_cents' => $cents]);
    }
}
