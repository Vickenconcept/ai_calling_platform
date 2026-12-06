<?php

namespace App\Calling\Voice;

use App\Calling\Data\ResolvedVoice;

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
                "{$providerKey} cannot speak {$profile->label}. The agent will use a generic voice in {$fallbackLanguage}.",
            ]);
        }

        $warnings = match ($entry['support']) {
            'approximate' => ["{$providerKey} has no exact {$profile->label} voice; the closest language is used and the accent will differ."],
            'unverified' => ["{$profile->label} on {$providerKey} is not verified yet: listen to a test call before using it with customers."],
            default => [],
        };
        if (empty($entry['voice_id']) && $entry['support'] !== 'native') {
            $warnings[] = 'No voice has been chosen for this profile yet; the provider default voice is used.';
        }

        return new ResolvedVoice($profile->id, $entry['voice_id'] ?? null, $entry['language'] ?? $fallbackLanguage, $entry['support'], $warnings);
    }
}
