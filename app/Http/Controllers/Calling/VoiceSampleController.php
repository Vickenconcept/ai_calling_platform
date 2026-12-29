<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\FailureLog;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Calling\Voice\VoiceProfileResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A short recording of how a voice sounds, taken from the voice service that would speak it. Anything that goes
 * wrong here only means no sample is offered: the agent builder carries on, and the failure is logged for the admin.
 */
class VoiceSampleController extends Controller
{
    public function __invoke(string $profile, VoiceProfileCatalog $catalog, VoiceProfileResolver $resolver, ProviderRegistry $registry): JsonResponse
    {
        abort_unless($catalog->find($profile), 404);

        try {
            // The service the platform mainly uses is asked first, so the sample is the voice calls will really have.
            $services = collect($registry->usableVoiceServices())->sortBy(fn (string $key) => $key === config('calling.default_voice_provider') ? 0 : 1)->values();

            foreach ($services as $service) {
                $voiceId = $resolver->resolve($profile, $service)->voiceId;

                if ($voiceId && ($url = $this->sampleFor($registry, $service)[$voiceId] ?? null)) {
                    return response()->json(['url' => $url]);
                }
            }
        } catch (Throwable $e) {
            FailureLog::record($e, 'Voice samples');
        }

        return response()->json(['url' => null, 'message' => 'There is no recording of this voice yet. Make a test call to hear it.']);
    }

    /** @return array<string, string> voice id => sample address, kept for a few hours so opening the list stays quick */
    private function sampleFor(ProviderRegistry $registry, string $service): array
    {
        return Cache::remember("calling:voice-samples:{$service}", now()->addHours(6), function () use ($registry, $service): array {
            $samples = [];

            foreach ($registry->voiceAgent($service)->listVoices() as $voice) {
                if ($voice->previewUrl) {
                    $samples[$voice->id] = $voice->previewUrl;
                }
            }

            return $samples;
        });
    }
}
