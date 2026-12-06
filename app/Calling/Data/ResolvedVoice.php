<?php

namespace App\Calling\Data;

final readonly class ResolvedVoice
{
    /** @param  list<string>  $warnings */
    public function __construct(
        public string $profileId,
        public ?string $voiceId,
        public string $language,
        public string $support,
        public array $warnings = [],
    ) {}
}
