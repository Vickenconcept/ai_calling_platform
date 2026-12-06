<?php

namespace App\Providers;

use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Providers\Telephony\CustomSipTelephonyProvider;
use App\Calling\Providers\Telephony\KrosAiTelephonyProvider;
use App\Calling\Providers\Telephony\PressOneSignalsTelephonyProvider;
use App\Calling\Providers\Telephony\VonageTelephonyProvider;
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
                ->registerVoiceAgent('fake', fn ($c) => new FakeVoiceAgentProvider)
                ->registerTelephony('krosai', fn ($c) => new KrosAiTelephonyProvider($c))
                ->registerTelephony('pressone', fn ($c) => new PressOneSignalsTelephonyProvider($c))
                ->registerTelephony('vonage', fn ($c) => new VonageTelephonyProvider($c))
                ->registerTelephony('custom_sip', fn ($c) => new CustomSipTelephonyProvider($c))
                ->registerTelephony('fake', fn ($c) => new FakeTelephonyProvider);
        });
    }
}
