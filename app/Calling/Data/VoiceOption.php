<?php

namespace App\Calling\Data;

final readonly class VoiceOption
{
    public function __construct(
        public string $id,
        public string $name,
        public string $provider = '',
        public string $gender = '',
        public ?string $accent = null,
        public ?string $language = null,
        public ?string $previewUrl = null,
    ) {}
}
