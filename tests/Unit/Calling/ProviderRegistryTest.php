<?php

namespace Tests\Unit\Calling;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\ProviderConfig;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Registry\ProviderRegistry;
use App\Models\ProviderSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ProviderRegistryTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    public function test_default_registry_knows_every_planned_adapter(): void
    {
        $r = app(ProviderRegistry::class);

        $this->assertEqualsCanonicalizing(['retell', 'elevenlabs', 'signalwire', 'fake'], $r->keys(ProviderKind::VoiceAgent));
        $this->assertEqualsCanonicalizing(['zernio', 'africastalking', 'pressone', 'signalwire', 'fake'], $r->keys(ProviderKind::Telephony));
    }

    public function test_a_new_provider_can_be_added_without_touching_callers(): void
    {
        $registry = (new ProviderRegistry)
            ->registerVoiceAgent('acme-voice', fn (ProviderConfig $c) => new class extends FakeVoiceAgentProvider
            {
                public function key(): string
                {
                    return 'acme-voice';
                }
            })
            ->registerTelephony('acme-tel', fn () => new FakeTelephonyProvider);

        $this->assertInstanceOf(VoiceAgentProvider::class, $registry->voiceAgent('acme-voice'));
        $this->assertSame('acme-voice', $registry->voiceAgent('acme-voice')->key());
        $this->assertInstanceOf(TelephonyProvider::class, $registry->telephony('acme-tel'));
    }

    public function test_unknown_provider_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ProviderRegistry)->voiceAgent('nope');
    }

    public function test_platform_default_is_used_when_the_tenant_has_no_setting(): void
    {
        [, $team] = $this->tenant();
        config(['calling.default_voice_provider' => 'fake', 'calling.default_telephony_provider' => 'fake']);

        $this->assertSame('fake', app(ProviderRegistry::class)->voiceAgentFor($team->id)->key());
        $this->assertSame('fake', app(ProviderRegistry::class)->telephonyFor($team->id)->key());
    }

    public function test_tenant_default_and_own_credentials_override_the_platform(): void
    {
        [, $team] = $this->tenant();
        config(['calling.providers.voice_agent.retell.credentials.api_key' => 'platform-key']);
        ProviderSetting::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'kind' => 'voice_agent', 'provider' => 'retell', 'mode' => 'byo',
            'credentials' => ['api_key' => 'tenant-key'], 'is_default' => true,
        ]);

        $registry = app(ProviderRegistry::class);
        $config = $registry->configFor($team->id, ProviderKind::VoiceAgent, 'retell');

        $this->assertTrue($config->isByo());
        $this->assertSame('tenant-key', $config->credential('api_key'));
        $this->assertInstanceOf(RetellVoiceAgentProvider::class, $registry->voiceAgentFor($team->id));
        $this->assertSame('platform-key', $registry->platformConfig(ProviderKind::VoiceAgent, 'retell')->credential('api_key'));
    }

    public function test_credentials_are_encrypted_at_rest_and_hidden(): void
    {
        [, $team] = $this->tenant();
        $s = ProviderSetting::withoutGlobalScopes()->create(['team_id' => $team->id, 'kind' => 'voice_agent', 'provider' => 'retell', 'credentials' => ['api_key' => 'secret-123']]);

        $raw = \DB::table('provider_settings')->where('id', $s->id)->value('credentials');
        $this->assertStringNotContainsString('secret-123', $raw);
        $this->assertArrayNotHasKey('credentials', $s->toArray());
    }

    public function test_a_disabled_tenant_setting_is_ignored(): void
    {
        [, $team] = $this->tenant();
        ProviderSetting::withoutGlobalScopes()->create(['team_id' => $team->id, 'kind' => 'voice_agent', 'provider' => 'retell', 'mode' => 'byo', 'credentials' => ['api_key' => 'x'], 'enabled' => false]);

        $this->assertFalse(app(ProviderRegistry::class)->configFor($team->id, ProviderKind::VoiceAgent, 'retell')->isByo());
    }

    public function test_unconfigured_providers_refuse_to_be_used(): void
    {
        [, $team] = $this->tenant();
        config(['calling.providers.voice_agent.retell.credentials.api_key' => null]);

        $this->expectException(ProviderNotConfigured::class);
        app(ProviderRegistry::class)->voiceAgentFor($team->id, 'retell');
    }
}
