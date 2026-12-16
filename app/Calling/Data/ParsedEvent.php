<?php

namespace App\Calling\Data;

use App\Calling\Enums\CallEventType;

/** A webhook normalised so the rest of the platform never sees vendor payloads. */
final readonly class ParsedEvent
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public string $eventKey,
        public CallEventType $type,
        public string $callId,
        public array $payload = [],
        public ?CallState $state = null,
        /** @var array{from: string, to: string}|null set when someone called one of our numbers */
        public ?array $inbound = null,
    ) {}
}
