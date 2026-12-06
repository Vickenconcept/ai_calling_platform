<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Enums\ProviderKind;
use App\Calling\Webhooks\WebhookIngestor;
use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request, WebhookIngestor $ingestor, string $kind, string $provider, ?string $team = null): JsonResponse
    {
        $teamId = null;
        if ($team !== null) {
            $teamId = Team::where('slug', $team)->value('id');
            abort_if($teamId === null, 404);
        }

        try {
            $result = $ingestor->receive($kind === 'voice' ? ProviderKind::VoiceAgent : ProviderKind::Telephony, $provider, $request->headers->all(), $request->getContent(), $teamId);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        return match ($result) {
            'invalid_signature' => response()->json(['status' => $result], 401),
            'invalid_payload' => response()->json(['status' => $result], 422),
            // Duplicates are acknowledged with 200 so the provider stops retrying.
            default => response()->json(['status' => $result]),
        };
    }
}
