<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\CallEventProcessor;
use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Registry\ProviderRegistry;
use App\Http\Controllers\Controller;
use App\Models\Call;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** Follows one test call while the owner watches, so it works even where webhooks cannot reach us. */
class TestCallController extends Controller
{
    /**
     * Follow a test call
     *
     * Poll this every 2 to 3 seconds after placing a test call. `status` moves from `queued` and `dialing` to
     * `in_progress` and then `completed` or `failed`. The `transcript` grows as people speak, and `summary`
     * and `outcome` are filled once the call is over. Only test calls can be read here; any other call is `404`.
     *
     * @response array{id: int, status: string, outcome: ?string, to_number: string, duration_seconds: ?int, summary: ?string, transcript: ?string, error: ?string}
     */
    #[Group('Test calls')]
    public function show(Call $call, ProviderRegistry $registry, CallEventProcessor $events): JsonResponse
    {
        abort_unless($call->is_test, 404);

        // An outcome is only written once the call is fully over.
        if ($call->provider_call_id && $call->outcome === null) {
            try {
                $state = $registry->voiceAgentFor($call->team_id, $call->voice_provider)->getCall($call->provider_call_id);
                $type = match ($state->status) {
                    CallStatus::InProgress => CallEventType::Started,
                    CallStatus::Completed => $state->summary !== null || $state->analysis !== [] ? CallEventType::Analyzed : CallEventType::Ended,
                    CallStatus::Failed => CallEventType::Failed,
                    default => null,
                };
                if ($type) {
                    $events->process(new ParsedEvent("poll:{$call->provider_call_id}", $type, $call->provider_call_id, [], $state));
                    $call->refresh();
                }
            } catch (ProviderException|ProviderNotConfigured $e) {
                report($e); // Show what we already know; the next poll tries again.
            }
        }

        return response()->json($call->only(['id', 'status', 'outcome', 'to_number', 'duration_seconds', 'summary', 'transcript', 'error']));
    }

    /**
     * Hang up a test call
     *
     * Ends a test call that is still ringing or in progress. Answers `422` if it cannot be ended from here; the
     * person can still hang up on their phone.
     *
     * @response array{ended: bool}
     */
    #[Group('Test calls')]
    public function end(Call $call, ProviderRegistry $registry): JsonResponse
    {
        abort_unless($call->is_test, 404);

        if ($call->provider_call_id && $call->outcome === null) {
            try {
                $registry->voiceAgentFor($call->team_id, $call->voice_provider)->endCall($call->provider_call_id);
            } catch (ProviderException|ProviderNotConfigured $e) {
                report($e);

                throw ValidationException::withMessages(['call' => 'The call could not be ended from here. Hang up on your phone.']);
            }
        }

        return response()->json(['ended' => true]);
    }
}
