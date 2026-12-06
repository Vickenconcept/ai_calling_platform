<?php

namespace App\Calling\Calls;

use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\TestCallRefused;
use App\Jobs\PlaceCallJob;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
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

    public function start(int $teamId, Agent $agent): Call
    {
        $settings = CallingSetting::forTeam($teamId);

        if (config('calling.kill_switch') || $settings->kill_switch) {
            throw new TestCallRefused('Calling is switched off.');
        }
        if (! $settings->test_number || ! $settings->test_number_confirmed_at) {
            throw new TestCallRefused('Save and confirm your own phone number before placing a test call.');
        }
        if ((int) $agent->team_id !== $teamId || $agent->status !== 'published') {
            throw new TestCallRefused('Publish the agent first.');
        }
        $from = PhoneNumber::withoutGlobalScopes()->where('team_id', $teamId)->where('status', 'active')->orderBy('id')->first();
        if (! $from) {
            throw new TestCallRefused('Add an active phone number first.');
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
            'status' => CallStatus::Queued->value,
            'scheduled_at' => now(),
        ]);

        PlaceCallJob::dispatch($call->id);

        return $call;
    }
}
