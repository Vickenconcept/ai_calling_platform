<?php

namespace App\Calling\Insights\Tools;

use App\Calling\Insights\CallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ListIssues implements Tool
{
    public function __construct(private readonly CallLookup $lookup) {}

    public function description(): string
    {
        return 'The points callers keep raising, with exact counts for each period (use these for any "how many"), trend, whether the owner marked them fixed, and example quotes with call numbers.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->issues());
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
