<?php

namespace App\Calling\Data;

final readonly class CallRequest
{
    /**
     * @param  array<string, string>  $variables  values the agent prompt can reference
     * @param  array<string, mixed>  $metadata  echoed back by the provider (call id, tenant id, ...)
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $idempotencyKey,
        public ?string $agentId = null,
        public array $variables = [],
        public array $metadata = [],
        public ?int $maxCallSeconds = null,
    ) {}
}
