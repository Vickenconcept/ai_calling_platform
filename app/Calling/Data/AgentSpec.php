<?php

namespace App\Calling\Data;

/** Provider-neutral agent definition. Adapters turn it into vendor config. */
final readonly class AgentSpec
{
    /**
     * @param  list<array<string, mixed>>  $tools  neutral tool descriptors (end_call, transfer, custom webhooks)
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $name,
        public string $prompt,
        public ResolvedVoice $voice,
        public ?string $openingLine = null,
        public string $speakingSpeed = 'normal',
        public ?string $transferNumber = null,
        public ?string $webhookUrl = null,
        public ?string $inboundGreeting = null,
        public bool $recordingEnabled = false,
        public array $tools = [],
        public array $options = [],
    ) {}
}
