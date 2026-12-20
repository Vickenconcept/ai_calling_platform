<?php

namespace App\Providers;

use App\Calling\Providers\ElevenLabs\ElevenLabsVoiceAgentProvider;
use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Providers\SignalWire\SignalWireVoiceAgentProvider;
use App\Calling\Providers\Telephony\AfricasTalkingTelephonyProvider;
use App\Calling\Providers\Telephony\PressOneSignalsTelephonyProvider;
use App\Calling\Providers\Telephony\SignalWireTelephonyProvider;
use App\Calling\Providers\Telephony\ZernioTelephonyProvider;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class CallingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);

        $this->app->singleton(ProviderRegistry::class, function () {
            return (new ProviderRegistry)
                ->registerVoiceAgent('retell', fn ($c) => new RetellVoiceAgentProvider($c))
                ->registerVoiceAgent('elevenlabs', fn ($c) => new ElevenLabsVoiceAgentProvider($c))
                ->registerVoiceAgent('signalwire', fn ($c) => new SignalWireVoiceAgentProvider($c))
                ->registerVoiceAgent('fake', fn ($c) => new FakeVoiceAgentProvider)
                ->registerTelephony('zernio', fn ($c) => new ZernioTelephonyProvider($c))
                ->registerTelephony('africastalking', fn ($c) => new AfricasTalkingTelephonyProvider($c))
                ->registerTelephony('pressone', fn ($c) => new PressOneSignalsTelephonyProvider($c))
                ->registerTelephony('signalwire', fn ($c) => new SignalWireTelephonyProvider($c))
                ->registerTelephony('fake', fn ($c) => new FakeTelephonyProvider);
        });
    }
}
