<?php

namespace App\Calling\Voice;

use App\Calling\Data\ResolvedVoice;
use App\Calling\Support\PlatformSettings;

/**
 * Maps a neutral profile onto what a given voice provider can really do, and
 * says plainly when it cannot (so the UI can warn instead of silently falling
 * back to a generic voice).
 */
class VoiceProfileResolver
{
    public function __construct(private readonly VoiceProfileCatalog $catalog) {}

    public function resolve(?string $profileId, string $providerKey, string $fallbackLanguage = 'en-US'): ResolvedVoice
    {
        $profile = $this->catalog->find($profileId);
        if (! $profile) {
            return new ResolvedVoice((string) $profileId, null, $fallbackLanguage, 'native');
        }

        $entry = $profile->providers[$providerKey] ?? null;
        if ($entry === null || $entry['support'] === 'unsupported') {
            return new ResolvedVoice($profile->id, null, $fallbackLanguage, 'unsupported', [
                "There is no voice for {$profile->label} yet. The agent will speak {$fallbackLanguage} instead.",
            ]);
        }

        // A voice brought into Retell from the ElevenLabs library is the real accent, not a stand-in.
        $imported = $providerKey === 'retell' ? PlatformSettings::importedRetellVoice($profile->id) : null;
        if ($imported) {
            return new ResolvedVoice($profile->id, $imported, $entry['language'] ?? $fallbackLanguage, $profile->id === 'ng-pidgin' ? $entry['support'] : 'native');
        }

        $warnings = match ($entry['support']) {
            'approximate' => ["There is no exact {$profile->label} voice yet. The closest one is used, so the accent will differ."],
            'unverified' => ["{$profile->label} has not been checked by ear yet. Make a test call and listen before using it with customers."],
            default => [],
        };
        if (empty($entry['voice_id']) && $entry['support'] !== 'native') {
            $warnings[] = 'No special voice has been picked for this one yet, so the standard voice is used.';
        }

        return new ResolvedVoice($profile->id, $entry['voice_id'] ?? null, $entry['language'] ?? $fallbackLanguage, $entry['support'], $warnings);
    }

    /**
     * How a language is spoken at best across the given voice services, so what an agent builder is offered, and
     * warned about, follows the services in use instead of one fixed vendor.
     *
     * @param  list<string>  $providerKeys
     */
    public function best(?string $profileId, array $providerKeys, string $fallbackLanguage = 'en-US'): ResolvedVoice
    {
        // A voice picked for the accent beats a close language, which beats nothing.
        $rank = ['native' => 4, 'unverified' => 3, 'approximate' => 2, 'unsupported' => 0];
        $best = null;

        foreach ($providerKeys as $key) {
            $voice = $this->resolve($profileId, $key, $fallbackLanguage);
            if ($best === null || ($rank[$voice->support] ?? 0) > ($rank[$best->support] ?? 0)) {
                $best = $voice;
            }
        }

        return $best ?? $this->resolve($profileId, 'fake', $fallbackLanguage);
    }

    /** @param  list<string>  $providerKeys */
    public function bestSupport(?string $profileId, array $providerKeys): string
    {
        return $this->best($profileId, $providerKeys)->support;
    }
}
