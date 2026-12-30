<?php

namespace App\Calling\Data;

use App\Calling\Enums\CallStatus;
use Carbon\CarbonInterface;

final readonly class CallState
{
    /**
     * @param  list<array{role: string, content: string, at?: float|null}>  $transcript  at: seconds into the recording, when the service says
     * @param  array<string, mixed>  $analysis
     */
    public function __construct(
        public string $callId,
        public CallStatus $status,
        public ?string $disconnectionReason = null,
        public ?int $durationSeconds = null,
        public ?string $summary = null,
        public array $transcript = [],
        public ?string $recordingUrl = null,
        public array $analysis = [],
        public ?int $costCents = null,
        /** When it was picked up and when it ended, by the service's own clock. */
        public ?CarbonInterface $startedAt = null,
        public ?CarbonInterface $endedAt = null,
    ) {}
}
