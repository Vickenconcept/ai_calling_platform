<?php

namespace App\Calling\Registry;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\ProviderConfig;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Models\ProviderSetting;
use Closure;
use InvalidArgumentException;

/**
 * The single place that knows which adapters exist. Everything else asks the
 * registry for a contract. Adapters are registered as factories taking the
 * ProviderConfig resolved for the tenant (own credentials or the platform's).
 */
class ProviderRegistry
{
    /** @var array<string, Closure(ProviderConfig): VoiceAgentProvider> */
    private array $voiceAgents = [];

    /** @var array<string, Closure(ProviderConfig): TelephonyProvider> */
    private array $telephony = [];

    /** @param  Closure(ProviderConfig): VoiceAgentProvider  $factory */
    public function registerVoiceAgent(string $key, Closure $factory): static
    {
        $this->voiceAgents[$key] = $factory;

        return $this;
    }

    /** @param  Closure(ProviderConfig): TelephonyProvider  $factory */
    public function registerTelephony(string $key, Closure $factory): static
    {
        $this->telephony[$key] = $factory;

        return $this;
    }

    /** @return list<string> */
    public function keys(ProviderKind $kind): array
    {
        return array_keys($kind === ProviderKind::VoiceAgent ? $this->voiceAgents : $this->telephony);
    }

    /**
     * The AI voice services that can take a call right now: the ones with their keys in. Taking one away
     * (or losing its keys) shrinks this list and nothing else.
     *
     * @return list<string>
     */
    public function usableVoiceServices(): array
    {
        $ready = array_values(array_filter(
            array_diff($this->keys(ProviderKind::VoiceAgent), ['fake']),
            fn (string $key) => $this->voiceAgent($key)->configured(),
        ));

        return $ready ?: ['fake'];
    }

    public function has(ProviderKind $kind, string $key): bool
    {
        return in_array($key, $this->keys($kind), true);
    }

    public function voiceAgent(string $key, ?ProviderConfig $config = null): VoiceAgentProvider
    {
        $factory = $this->voiceAgents[$key] ?? throw new InvalidArgumentException("Unknown voice agent provider [{$key}]");

        return $factory($config ?? $this->platformConfig(ProviderKind::VoiceAgent, $key));
    }

    public function telephony(string $key, ?ProviderConfig $config = null): TelephonyProvider
    {
        $factory = $this->telephony[$key] ?? throw new InvalidArgumentException("Unknown telephony provider [{$key}]");

        return $factory($config ?? $this->platformConfig(ProviderKind::Telephony, $key));
    }

    /** The voice agent provider a tenant uses: their default setting, else the platform default. */
    public function voiceAgentFor(?int $teamId, ?string $key = null): VoiceAgentProvider
    {
        $key ??= $this->defaultKey($teamId, ProviderKind::VoiceAgent, (string) config('calling.default_voice_provider'));

        return $this->requireConfigured($this->voiceAgent($key, $this->configFor($teamId, ProviderKind::VoiceAgent, $key)));
    }

    public function telephonyFor(?int $teamId, ?string $key = null): TelephonyProvider
    {
        $key ??= $this->defaultKey($teamId, ProviderKind::Telephony, (string) config('calling.default_telephony_provider'));

        return $this->requireConfigured($this->telephony($key, $this->configFor($teamId, ProviderKind::Telephony, $key)));
    }

    /** Tenant's own settings if they brought their own account, else the platform's. */
    public function configFor(?int $teamId, ProviderKind $kind, string $key): ProviderConfig
    {
        if ($teamId !== null) {
            $setting = ProviderSetting::withoutGlobalScopes()
                ->where('team_id', $teamId)->where('kind', $kind->value)->where('provider', $key)->where('enabled', true)
                ->first();
            if ($setting && $setting->mode === 'byo') {
                return new ProviderConfig('byo', (array) $setting->credentials, (array) $setting->options);
            }
        }

        return $this->platformConfig($kind, $key);
    }

    public function platformConfig(ProviderKind $kind, string $key): ProviderConfig
    {
        $c = (array) config("calling.providers.{$kind->value}.{$key}", []);

        return new ProviderConfig('managed', (array) ($c['credentials'] ?? []), (array) ($c['options'] ?? []));
    }

    private function defaultKey(?int $teamId, ProviderKind $kind, string $platformDefault): string
    {
        if ($teamId !== null) {
            $key = ProviderSetting::withoutGlobalScopes()
                ->where('team_id', $teamId)->where('kind', $kind->value)->where('enabled', true)->where('is_default', true)
                ->value('provider');
            if (is_string($key) && $this->has($kind, $key)) {
                return $key;
            }
        }

        return $platformDefault;
    }

    /**
     * @template T of VoiceAgentProvider|TelephonyProvider
     *
     * @param  T  $provider
     * @return T
     */
    private function requireConfigured(VoiceAgentProvider|TelephonyProvider $provider): VoiceAgentProvider|TelephonyProvider
    {
        if (! $provider->configured()) {
            throw new ProviderNotConfigured("{$provider->label()} is not configured");
        }

        return $provider;
    }
}
