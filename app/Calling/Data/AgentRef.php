<?php

namespace App\Calling\Data;

final readonly class AgentRef
{
    /** @param  array<string, string>  $extra  vendor ids that must be kept to update the agent later */
    public function __construct(
        public string $agentId,
        public array $extra = [],
    ) {}
}
