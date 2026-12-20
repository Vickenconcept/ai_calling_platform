<?php

namespace App\Calling\Calls;

use App\Calling\Billing\Credits;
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
    public const MAX_PER_HOUR = 5;

    public function __construct(
        private readonly NumberRouting $routing,
        private readonly ProviderRegistry $registry,
        private readonly CallingNumbers $numbers,
    ) {}

    public function start(int $teamId, Agent $agent, ?int $numberId = null, ?int $contactId = null): Call
    {
        $settings = CallingSetting::forTeam($teamId);

        if (config('calling.kill_switch') || $settings->kill_switch) {
            throw new TestCallRefused('Calling is switched off.');
        }
        // A finished free trial ends the free test calls too.
        if (app(Trial::class)->status($teamId) !== null && ! app(Credits::class)->hasCredit($teamId)) {
            throw new TestCallRefused('Your free trial has ended. Ask us to add credit to keep calling.');
        }
        if (! $settings->test_number || ! $settings->test_number_confirmed_at) {
            throw new TestCallRefused('Save and confirm your own phone number before placing a test call.');
        }
        if ((int) $agent->team_id !== $teamId || $agent->status !== 'published') {
            throw new TestCallRefused('Publish the agent first.');
        }
        $country = PhoneRegions::country($settings->test_number);
        $active = $this->numbers->available($teamId);
        if ($numberId) {
            $active = $active->where('id', $numberId);
        }
        if ($active->isEmpty()) {
            throw new TestCallRefused('No phone number is ready to call from yet.');
        }
        // A number really connected to the voice provider beats a leftover sandbox one.
        $voiceKey = $this->registry->voiceAgentFor($teamId, $agent->voice_provider)->key();
        $from = $active->sortByDesc(fn (PhoneNumber $n) => $n->voice_provider === $voiceKey)->first(fn (PhoneNumber $n) => $this->routing->canCall($n->telephony_provider, $country));
        if (! $from) {
            throw new TestCallRefused('None of your numbers can call that country. Get a local number for it first.');
        }
        // A number lives at one voice service and the agent speaks through another: the call would only fail there.
        if ($from->voice_provider && $from->voice_provider !== $voiceKey) {
            throw new TestCallRefused("This agent speaks through {$voiceKey}, but ".$from->e164." is connected to {$from->voice_provider}. Choose the same AI voice for both on the Services page.");
        }
        $recent = Call::withoutGlobalScopes()->where('team_id', $teamId)->where('is_test', true)->where('created_at', '>', now()->subHour())->count();
        if ($recent >= self::MAX_PER_HOUR) {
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
