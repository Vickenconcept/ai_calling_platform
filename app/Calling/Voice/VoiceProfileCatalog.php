<?php

namespace App\Calling\Voice;

use App\Calling\Data\VoiceProfile;

class VoiceProfileCatalog
{
    /** @return list<VoiceProfile> */
    public function all(): array
    {
        return array_map(fn (array $p) => new VoiceProfile(
            $p['id'], $p['label'], $p['region'], $p['accent'], $p['language'], $p['gender'], $p['languages'], $p['providers'] ?? [],
        ), (array) config('voice_profiles.profiles', []));
    }

    public function find(?string $id): ?VoiceProfile
    {
        foreach ($this->all() as $profile) {
            if ($profile->id === $id) {
                return $profile;
            }
        }

        return null;
    }

    /** @return list<VoiceProfile> */
    public function forRegion(string $region): array
    {
        return array_values(array_filter($this->all(), fn (VoiceProfile $p) => $p->region === strtoupper($region)));
    }
}
