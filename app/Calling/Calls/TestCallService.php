<?php

namespace App\Calling\Calls;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Billing\Trial;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\TestCallRefused;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PhoneRegions;
use App\Jobs\PlaceCallJob;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\PhoneNumber;
use Illuminate\Support\Str;

/**
 * Test calls ring ONLY the owner's own confirmed number. There is deliberately
 * no parameter for a destination: the target is always CallingSetting::test_number,
 * so a test call can never be used to reach a lead or anyone else.
 */
class TestCallService
{
    public function __construct(
        private readonly NumberRouting $routing,
        private readonly ProviderRegistry $registry,
        private readonly CallingNumbers $numbers,
    ) {}

    /**
     * How many test calls are left in the past hour's allowance, and the seconds until one frees up when
     * none are. The hour rolls: each call stops counting sixty minutes after it was placed.
     *
     * @return array{limit: int, left: int, retry_after: int}
     */
    public function allowance(int $teamId): array
    {
        $limit = (int) config('calling.test_calls_per_hour');
        $placed = Call::withoutGlobalScopes()->where('team_id', $teamId)->where('is_test', true)
            ->where('created_at', '>', now()->subHour())->latest()->limit($limit)->pluck('created_at');
        $left = max(0, $limit - $placed->count());

        return [
            'limit' => $limit,
            'left' => $left,
            'retry_after' => $left > 0 ? 0 : max(1, (int) ceil(now()->diffInSeconds($placed->last()->addHour()))),
        ];
    }

    /** The test call still ringing or talking, so a window closed during it can pick it up again. */
    public function running(int $teamId): ?Call
    {
        // One untouched for half an hour is stuck, not ringing: the scheduler closes those.
        return Call::withoutGlobalScopes()->where('team_id', $teamId)->where('is_test', true)
            ->whereIn('status', CallStatus::active())->whereNull('outcome')
            ->where('updated_at', '>', now()->subMinutes(30))->latest('id')->first();
    }

    public function start(int $teamId, Agent $agent, ?int $numberId = null, ?int $contactId = null): Call
    {
        $settings = CallingSetting::forTeam($teamId);

        if (config('calling.kill_switch') || $settings->kill_switch) {
            throw new TestCallRefused('Calling is switched off.');
        }
        if (! app(Credits::class)->hasCredit($teamId)) {
            if (app(Trial::class)->status($teamId) !== null) {
                throw new TestCallRefused('Your free trial has ended. '.app(Plans::class)->howToGoOn($teamId).' in Billing to keep calling.');
            }

            throw new TestCallRefused('You have no credit left. '.app(Plans::class)->howToGoOn($teamId).' in Billing to keep calling.');
        }
        if (! $settings->test_number || ! $settings->test_number_confirmed_at) {
            throw new TestCallRefused('Save and confirm your own phone number before placing a test call.');
        }
        if ((int) $agent->team_id !== $teamId || $agent->status !== 'published') {
            throw new TestCallRefused('Publish the agent first.');
        }
        $country = PhoneRegions::country($settings->test_number);
        $active = $this->numbers->lines($teamId);
        if ($numberId) {
            $active = $active->where('id', $numberId);
        }
        if ($active->isEmpty()) {
            throw new TestCallRefused('No phone number is ready to call from yet.');
        }
        // A number really connected to the voice provider beats a leftover sandbox one.
        $voiceKey = $this->registry->voiceAgentFor($teamId, $agent->voice_provider)->key();
        // Their own number comes before a shared one.
        $from = $active->sortBy(fn (PhoneNumber $n) => [$n->team_id === $teamId ? 0 : 1, $n->voice_provider === $voiceKey ? 0 : 1])->first(fn (PhoneNumber $n) => $this->routing->canCall($n->telephony_provider, $country));
        if (! $from) {
            throw new TestCallRefused('None of your numbers can call that country. Ask us to set one up for it.');
        }
        if ($this->allowance($teamId)['left'] === 0) {
            throw new TestCallRefused('Test call limit reached; try again later.');
        }

        $call = Call::withoutGlobalScopes()->create([
            'team_id' => $teamId,
            'agent_id' => $agent->id,
            'agent_version' => $agent->version,
            'is_test' => true,
            'idempotency_key' => 'test-'.$teamId.'-'.Str::uuid(),
            'telephony_provider' => $from->telephony_provider,
            'from_number' => $from->e164,
            'to_number' => $settings->test_number,
            // Only this workspace's contacts; any other id is ignored.
            'practice_contact_id' => $contactId ? Contact::withoutGlobalScopes()->where('team_id', $teamId)->whereKey($contactId)->value('id') : null,
            'status' => CallStatus::Queued->value,
            'scheduled_at' => now(),
        ]);

        PlaceCallJob::dispatch($call->id);

        return $call;
    }
}
