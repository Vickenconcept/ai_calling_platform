<?php

namespace App\Calling\Data;

/**
 * A regional voice choice: language + accent + voice. It is provider neutral;
 * VoiceProfileResolver maps it onto whatever a given provider can actually do.
 */
final readonly class VoiceProfile
{
    /**
     * @param  list<string>  $languages  ISO-ish codes the persona can converse in (en, yo, ig, ha, pcm)
     * @param  array<string, array{voice_id: ?string, language: ?string, support: string}>  $providers
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $region,
        public string $accent,
        public string $language,
        public string $gender,
        public array $languages,
        public array $providers = [],
    ) {}
}
