<?php

namespace App\Calling\Voice;

use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\FailureLog;
use App\Calling\Support\PlatformSettings;
use Throwable;

/** Brings the local ElevenLabs library voices into Retell so calls there sound as local as calls on ElevenLabs. */
class RetellVoiceImporter
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /**
     * The starter voices, by ElevenLabs voice id, with the profiles each one speaks for.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function starterVoices(): array
    {
        $owners = (array) config('voice_profiles.elevenlabs_library', []);
        $byVoice = [];

        foreach ((array) config('voice_profiles.profiles', []) as $profile) {
            $eleven = $profile['providers']['elevenlabs'] ?? [];
            $speaksOnRetell = ($profile['providers']['retell']['language'] ?? null) !== null;

            if ($speaksOnRetell && ! empty($eleven['voice_id']) && isset($owners[$eleven['voice_id']])) {
                $byVoice[$eleven['voice_id']][] = $profile;
            }
        }

        return $byVoice;
    }

    /**
     * The starter voices not on Retell yet, by name, so the admin can be offered to add them back.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $done = PlatformSettings::importedRetellVoices();
        $missing = [];

        foreach ($this->starterVoices() as $profiles) {
            if (array_filter($profiles, fn (array $p) => ! isset($done[$p['id']]))) {
                $missing[] = $profiles[0]['label'];
            }
        }

        return $missing;
    }

    /**
     * One voice that fails is logged and skipped; the rest still come in.
     *
     * @return array{added: array<string, string>, failed: array<string, string>, ready: bool}
     */
    public function run(): array
    {
        $retell = $this->registry->voiceAgent('retell');
        if (! $retell instanceof RetellVoiceAgentProvider || ! $retell->configured()) {
            return ['added' => [], 'failed' => [], 'ready' => false];
        }

        $owners = (array) config('voice_profiles.elevenlabs_library', []);
        $done = PlatformSettings::importedRetellVoices();
        $byVoice = $this->starterVoices();

        $added = $failed = [];
        foreach ($byVoice as $voiceId => $profiles) {
            $label = $profiles[0]['label'];

            try {
                $retellId = $retell->importCommunityVoice('elevenlabs', $voiceId, 'Calling · '.$label, $owners[$voiceId]);
            } catch (Throwable $e) {
                FailureLog::record($e, 'Voice import');
                $failed[$label] = $e->getMessage();

                continue;
            }

            foreach ($profiles as $profile) {
                $done[$profile['id']] = $retellId;
            }
            $added[$label] = $retellId;
        }

        PlatformSettings::saveImportedRetellVoices($done);

        return ['added' => $added, 'failed' => $failed, 'ready' => true];
    }
}
