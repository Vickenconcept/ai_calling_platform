<?php

namespace App\Calling\Insights\Tools;

use App\Calling\Insights\CallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class CallFigures implements Tool
{
    public function __construct(private readonly CallLookup $lookup) {}

    public function description(): string
    {
        return 'Counts for the last 7 days against the 7 before: calls, answered, complaints, unhappy callers, appointments, and the best hours to call.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->figures());
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
