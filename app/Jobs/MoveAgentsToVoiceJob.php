<?php

namespace App\Jobs;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * After the admin switches the AI voice, published agents are published again on the new one so
 * their calls keep working. One agent failing never stops the others. Nigerian workspaces stay
 * where they are: their numbers come from a Nigerian carrier that only the first voice service can use.
 */
class MoveAgentsToVoiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $voice)
    {
        $this->onQueue(config('calling.queues.voice'));
    }

    public function handle(AgentPublisher $publisher, TenantContext $tenant, ProviderRegistry $registry, NumberProvisioner $numbers): void
    {
        $this->moveNumbers($registry, $numbers);
        $nigerian = CallingSetting::withoutGlobalScopes()->where('country', 'NG')->pluck('team_id');

        Agent::withoutGlobalScopes()
            ->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('voice_provider')->orWhere('voice_provider', '!=', $this->voice))
            ->whereNotIn('team_id', $nigerian)
            ->lazyById(100)
            ->each(function (Agent $agent) use ($publisher, $tenant) {
                try {
                    // Whatever was made for the old service means nothing to the new one.
                    $agent->forceFill(['voice_provider' => $this->voice, 'provider_agent_id' => null, 'provider_refs' => null]);
                    $tenant->run($agent->team_id, fn () => $publisher->publish($agent));
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }

    /**
     * A number lives at one voice service. When the new one takes numbers over SIP, each number is added
     * there too; the old copy is dropped. A number that was at no voice service (the last one did not take
     * numbers) is added as well. Nigerian numbers stay put, like the agents.
     */
    private function moveNumbers(ProviderRegistry $registry, NumberProvisioner $numbers): void
    {
        if (! $registry->voiceAgent($this->voice)->capabilities()['sip_import']) {
            $this->releaseOwnNumbers($registry);

            return;
        }

        PhoneNumber::withoutGlobalScopes()
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('voice_provider')->orWhere('voice_provider', '!=', $this->voice))
            ->where(fn ($q) => $q->whereNull('country')->orWhere('country', '!=', 'NG'))
            ->lazyById(100)
            ->each(function (PhoneNumber $number) use ($registry, $numbers) {
                try {
                    if ($number->voice_provider) {
                        rescue(fn () => $registry->voiceAgent($number->voice_provider)->deleteNumber($number->e164));
                    }
                    $number->update(['status' => 'connecting', 'voice_provider' => null, 'last_error' => null]);
                    $numbers->queueConnect($number);
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }

    /**
     * A voice service that takes no numbers calls only from those bought from the same company, so those
     * are let go by their old voice service. Numbers from other companies stay where they can still call.
     */
    private function releaseOwnNumbers(ProviderRegistry $registry): void
    {
        PhoneNumber::withoutGlobalScopes()
            ->where('telephony_provider', $this->voice)->whereNotNull('voice_provider')->where('voice_provider', '!=', $this->voice)
            ->where(fn ($q) => $q->whereNull('country')->orWhere('country', '!=', 'NG'))
            ->lazyById(100)
            ->each(function (PhoneNumber $number) use ($registry) {
                try {
                    rescue(fn () => $registry->voiceAgent($number->voice_provider)->deleteNumber($number->e164));
                    $number->update(['voice_provider' => null, 'sip_reference' => null]);
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }
}
