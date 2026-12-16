<?php

namespace App\Calling\Insights\Tools;

use App\Calling\Insights\CallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadCall implements Tool
{
    public function __construct(private readonly CallLookup $lookup) {}

    public function description(): string
    {
        return 'The transcript and summary of one call, by its number.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->read((int) ($request['call'] ?? 0)));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['call' => $schema->integer()->required()];
    }
}
