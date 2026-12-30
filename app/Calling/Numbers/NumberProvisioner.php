<?php

namespace App\Calling\Numbers;

use App\Calling\Billing\Credits;
use App\Calling\Calls\AgentPublisher;
use App\Calling\Contracts\AcceptsDialIn;
use App\Calling\Contracts\AnswersInboundCalls;
use App\Calling\Contracts\DialsIntoVoiceAgent;
use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Data\AgentRef;
use App\Calling\Data\AvailableNumber;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Data\SipTrunk;
use App\Calling\Enums\CallStatus;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderUnavailable;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Registry\ProviderRegistry;
use App\Jobs\ConnectNumberJob;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Gets numbers from any carrier and connects them to the voice provider. Buying and connecting
 * are separate steps: a paid number is recorded first, and connecting is queued and retried,
 * so a voice provider outage never loses a number or blocks the purchase.
 */
class NumberProvisioner
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly NumberRouting $routing,
        private readonly Credits $credits,
        private readonly NumberRentals $rentals,
        private readonly AgentPublisher $agents,
    ) {}

    /**
     * Numbers on sale. They are remembered for 30 minutes: only these can be bought, at this price.
     *
     * @return list<AvailableNumber>
     */
    public function search(int $teamId, string $carrierKey, string $country): array
    {
        $this->assertOffered($carrierKey, $country);
        $found = $this->registry->telephonyFor($teamId, $carrierKey)->searchNumbers(new NumberSearchCriteria($country));

        $minimum = (int) config('calling.numbers.monthly_fee_cents');
        // Our price: the carrier's cost plus the markup, never under the minimum.
        $markedUp = fn (int $cents) => (int) ceil($cents * (100 + (int) config('calling.numbers.markup_percent')) / 100);

        return array_map(function (AvailableNumber $n) use ($teamId, $carrierKey, $minimum, $markedUp) {
            $offer = new AvailableNumber(
                $n->e164, $n->country, $n->type, max($minimum, $markedUp($n->monthlyCostCents)),
                $markedUp($n->setupCostCents), $n->capabilities, $n->providerOfferId,
            );
            Cache::put($this->offerKey($teamId, $carrierKey, $n->e164), (array) $offer, now()->addMinutes(30));

            return $offer;
        }, $found);
    }

    /** Spends money at the carrier. */
    public function purchase(int $teamId, string $carrierKey, string $e164): PhoneNumber
    {
        if (! config('calling.numbers.allow_purchase')) {
            throw new NumberSetupException('Getting new numbers is not enabled.');
        }
        $offer = Cache::get($this->offerKey($teamId, $carrierKey, $e164));
        if (! $offer) {
            throw new NumberSetupException('That offer has expired. Search again.');
        }
        $this->assertOffered($carrierKey, $offer['country']);
        $carrier = $this->registry->telephonyFor($teamId, $carrierKey);
        $managed = ! $this->registry->configFor($teamId, ProviderKind::Telephony, $carrierKey)->isByo();
        $fee = (int) $offer['monthlyCostCents'];

        $lock = Cache::lock("calling:number-purchase:{$teamId}", 90);
        if (! $lock->get()) {
            throw new NumberSetupException('Another number is being bought. Wait a moment.');
        }

        try {
            $this->assertNotHeld($teamId, $e164);
            if (PhoneNumber::withoutGlobalScopes()->where('team_id', $teamId)->where('e164', $e164)->exists()) {
                throw new NumberSetupException('You already have that number.');
            }
            if ($managed && ! $this->credits->isPlatformTeam($teamId)) {
                $this->assertCanAfford($teamId, $fee + (int) $offer['setupCostCents']);
            }

            // Recorded before paying, so a lost reply can never leave a paid number unknown.
            $number = PhoneNumber::create([
                'team_id' => $teamId, 'e164' => $e164, 'country' => $offer['country'], 'telephony_provider' => $carrierKey,
                'source' => $managed ? 'managed' : 'purchased', 'monthly_cost_cents' => $fee, 'setup_cost_cents' => (int) $offer['setupCostCents'], 'status' => 'ordering',
            ]);

            try {
                $bought = $carrier->buyNumber(new AvailableNumber(...[...$offer, 'reference' => "aicp-team{$teamId}-".sha1($e164)]));
            } catch (ProviderUnavailable|UnsupportedOperation $e) {
                $number->delete(); // Nothing was sent.

                throw $e;
            } catch (ProviderException $e) {
                if (! $e->retryable) {
                    $number->delete(); // The carrier said no.

                    throw $e;
                }
                report($e);
                $number->update(['last_error' => 'The provider did not confirm the order. We are checking; do not buy it again.']);
                $this->queueConnect($number);

                return $number;
            }

            $number->update(['provider_number_id' => $bought->providerNumberId, 'status' => 'connecting']);
            $this->rentals->start($number);
        } finally {
            $lock->release();
        }

        $this->queueConnect($number);

        return $number->refresh();
    }

    public function queueConnect(PhoneNumber $number): void
    {
        // With a synchronous queue the job runs here; its failure is recorded on the number, not thrown at the buyer.
        rescue(function () use ($number) {
            ConnectNumberJob::dispatch($number->id);
        });
    }

    /**
     * Carrier line -> voice provider. Safe to run again. `$voiceKey` connects the number to that voice service
     * instead of the platform's current one, for a number only one service can serve.
     */
    public function connect(PhoneNumber $number, ?string $voiceKey = null): void
    {
        if ($number->status === 'active' && $number->voice_provider) {
            return;
        }
        $carrier = $this->carrier($number);
        $isNew = ! $number->sip_reference;

        if ($number->source !== 'byo' && ! $number->provider_number_id) {
            $id = $carrier->findNumberId($number->e164)
                ?? throw new ProviderException('The carrier has not confirmed this order.');
            $number->update(['provider_number_id' => $id, 'status' => 'connecting']);
        }
        $this->rentals->start($number); // Charged once, even when the first try to charge was lost.

        $voice = $this->registry->voiceAgentFor($number->team_id, $voiceKey);
        if ($carrier instanceof DialsIntoVoiceAgent && $carrier->dialsIn()) {
            // The carrier rings the person and connects the call to the voice service, so nothing is imported.
            if (! $voice instanceof AcceptsDialIn) {
                throw new ProviderException($voice->label().' cannot take calls from this number. Choose another AI voice on the Services page.');
            }
            $number->update(['status' => 'active', 'voice_provider' => $voice->key(), 'last_error' => null]);
            $this->answerByDefault($number);

            return;
        }
        if (! $voice->capabilities()['sip_import']) {
            $number->update(['status' => 'active', 'last_error' => null]);

            return;
        }

        $carrierId = (string) $number->provider_number_id;
        if ($number->sip_reference) {
            $carrier->removeSipTrunk($carrierId, $number->sip_reference); // Left over from an earlier try.
            $number->update(['sip_reference' => null]);
        }

        $trunk = $carrier->sipTrunk($carrierId);
        if (! $trunk) {
            $number->update(['status' => 'needs_setup', 'last_error' => 'This number needs more setup before it can make calls.']);

            return;
        }

        try {
            $this->importOrTakeOver($voice, $number->e164, $trunk);
            $answering = $number->inbound_agent_id ? Agent::withoutGlobalScopes()->find($number->inbound_agent_id) : null;
            if ($answering && ($answeringId = $this->agents->agentIdOn($answering, $voice->key()))) {
                $voice->setInboundAgent($number->e164, new AgentRef($answeringId));
            }
        } catch (Throwable $e) {
            rescue(fn () => $carrier->removeSipTrunk($carrierId, $trunk->reference));

            throw $e;
        }

        $number->update(['status' => 'active', 'sip_reference' => $trunk->reference, 'voice_provider' => $voice->key(), 'last_error' => null]);
        $this->syncInboundWebhook($number);
        if ($isNew) {
            $this->answerByDefault($number);
        }
    }

    /**
     * A voice service holds a number only once. If it already has this one, from an earlier install of the
     * app or added by hand, that copy is replaced so that this server's details are the ones in use.
     */
    private function importOrTakeOver(VoiceAgentProvider $voice, string $e164, SipTrunk $trunk): void
    {
        try {
            $voice->importNumber($e164, $trunk);
        } catch (ProviderException $e) {
            if (! preg_match('/already|exists|duplicate|in use/i', $e->getMessage())) {
                throw $e;
            }
            $voice->deleteNumber($e164);
            $voice->importNumber($e164, $trunk);
        }
    }

    /**
     * A workspace with one live agent expects it to pick up on its new number. With several, the owner chooses;
     * until then people ringing back reach the agent who called them. Never stops a number from connecting.
     */
    private function answerByDefault(PhoneNumber $number): void
    {
        if ($number->shared || $number->inbound_agent_id) {
            return;
        }

        rescue(function () use ($number) {
            $agents = Agent::withoutGlobalScopes()->where('team_id', $number->team_id)->where('status', 'published')->limit(2)->get();
            if ($agents->count() === 1) {
                $this->setAnswering($number, $agents->first());
            }
        });
    }

    /**
     * Has the voice service ask us who should answer each incoming call. Never stops a number from connecting:
     * without it the number's own answering agent still picks up.
     */
    public function syncInboundWebhook(PhoneNumber $number): void
    {
        $base = rtrim((string) config('calling.webhook_base_url'), '/');
        if ($base === '' || ! $number->voice_provider) {
            return;
        }

        rescue(function () use ($number, $base) {
            $voice = $this->registry->voiceAgentFor($number->team_id, $number->voice_provider);
            if ($voice instanceof AnswersInboundCalls) {
                $voice->setInboundWebhook($number->e164, $base.'/webhooks/voice/'.$voice->key().'/inbound');
            }
        });
    }

    /** Chooses which agent picks up when someone calls the number; null means nobody. */
    public function setAnswering(PhoneNumber $number, ?Agent $agent): void
    {
        if ($number->status !== 'active' || ! $number->voice_provider) {
            throw new NumberSetupException('Connect this number first.');
        }
        if ($agent && $agent->status !== 'published') {
            throw new NumberSetupException('Put that agent live first.');
        }
        // An agent that lives at another voice service is made at this number's one, as it is for calls going out.
        $agentId = $agent ? $this->agents->agentIdOn($agent, $number->voice_provider) : null;

        $this->registry->voiceAgentFor($number->team_id, $number->voice_provider)
            ->setInboundAgent($number->e164, $agent ? new AgentRef((string) $agentId) : null);
        $number->update(['inbound_agent_id' => $agent?->id, 'answering_paused' => false]);
    }

    /** Disconnects, and gives back a number bought through the app so it stops being billed. */
    public function remove(PhoneNumber $number): void
    {
        if (Campaign::withoutGlobalScopes()->where('phone_number_id', $number->id)->where('status', 'running')->exists()) {
            throw new NumberSetupException('A running campaign uses this number. Pause it first.');
        }
        if (Call::withoutGlobalScopes()->where('from_number', $number->e164)
            ->when(! $number->shared, fn ($query) => $query->where('team_id', $number->team_id))
            ->whereIn('status', [CallStatus::Queued->value, CallStatus::Dialing->value, CallStatus::InProgress->value])->exists()) {
            throw new NumberSetupException('A call from this number is still going. Try again when it ends.');
        }

        try {
            if ($number->voice_provider) {
                $this->registry->voiceAgentFor($number->team_id, $number->voice_provider)->deleteNumber($number->e164);
                $number->update(['voice_provider' => null, 'status' => 'error']);
            }
            if ($number->source !== 'byo') {
                $carrier = $this->carrier($number);
                $carrierId = $number->provider_number_id ?: $carrier->findNumberId($number->e164);
                if ($carrierId) {
                    $carrier->removeSipTrunk($carrierId, $number->sip_reference);
                    $carrier->releaseNumber($carrierId);
                }
            }
        } catch (Throwable $e) {
            $number->update(['status' => 'error', 'last_error' => 'Removing did not finish. Remove it again.']);

            throw $e;
        }

        $number->delete();
    }

    public function assertCanAfford(int $teamId, int $cents): void
    {
        if (! config('calling.billing.allow_negative_balance') && $this->credits->balanceCents($teamId) < $cents) {
            throw new NumberSetupException('This number costs '.number_format($cents / 100, 2).' to start. Add credit first.');
        }
    }

    public function assertNotHeld(int $teamId, string $e164): void
    {
        if (PhoneNumber::withoutGlobalScopes()->where('e164', $e164)->where('team_id', '!=', $teamId)->exists()) {
            throw new NumberSetupException('That number is already in use.');
        }
    }

    public function assertOffered(string $carrierKey, string $country): void
    {
        if (! in_array($carrierKey, $this->routing->carriersFor($country), true)) {
            throw new NumberSetupException('That provider does not supply numbers for this country.');
        }
    }

    private function carrier(PhoneNumber $number): TelephonyProvider
    {
        return $this->registry->telephony(
            $number->telephony_provider,
            $this->registry->configFor($number->team_id, ProviderKind::Telephony, $number->telephony_provider),
        );
    }

    private function offerKey(int $teamId, string $carrierKey, string $e164): string
    {
        return "calling:offer:{$teamId}:{$carrierKey}:{$e164}";
    }
}
