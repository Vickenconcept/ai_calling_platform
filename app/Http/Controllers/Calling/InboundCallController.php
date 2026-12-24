<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Contracts\AnswersInboundCalls;
use App\Calling\Inbound\InboundRouter;
use App\Calling\Registry\ProviderRegistry;
use App\Http\Controllers\Controller;
use App\Models\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * A voice service asks here, as a call arrives, which agent should answer and what it should know about the
 * caller. Whatever goes wrong, the answer is an empty one, so the call still connects to the number's own agent.
 */
class InboundCallController extends Controller
{
    public function __invoke(Request $request, string $provider, ProviderRegistry $registry, InboundRouter $router, AgentPublisher $agents): JsonResponse
    {
        try {
            $voice = $registry->voiceAgentFor(null, $provider);
        } catch (Throwable) {
            abort(404);
        }
        abort_unless($voice instanceof AnswersInboundCalls, 404);

        if (! $voice->verifyInboundRequest($request->headers->all(), $request->getContent())) {
            return response()->json(['status' => 'invalid_signature'], 401);
        }

        $incoming = $voice->parseInboundRequest($request->json()->all());
        if (! $incoming) {
            return response()->json(['status' => 'invalid_payload'], 422);
        }

        try {
            $route = $router->route($incoming['to'], $incoming['from']);
            $agentId = null;
            if ($route?->agent) {
                $number = PhoneNumber::withoutGlobalScopes()->where('e164', $incoming['to'])->first();
                $agentId = $agents->agentIdOn($route->agent, $number?->voice_provider ?: $provider);
            }
            if ($route && $incoming['call_id'] !== '') {
                $router->remember($incoming['call_id'], $route);
            }
        } catch (Throwable $e) {
            report($e);

            return response()->json($voice->inboundAnswer(null, []));
        }

        return response()->json($voice->inboundAnswer($agentId, $route?->variables() ?? []));
    }
}
