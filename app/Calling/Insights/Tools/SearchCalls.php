<?php

namespace App\Calling\Insights\Tools;

use App\Calling\Insights\CallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class SearchCalls implements Tool
{
    public function __construct(private readonly CallLookup $lookup) {}

    public function description(): string
    {
        return 'Finds calls by a word or topic, a kind of point, and how many days back. Returns call numbers and what was said.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->search($request['words'] ?? null, $request['kind'] ?? null, (int) ($request['days'] ?? 30)));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'words' => $schema->string()->description('A word or topic to look for. Empty for any.'),
            'kind' => $schema->string()->enum(['complaint', 'praise', 'request', 'unanswered']),
            'days' => $schema->integer()->description('How far back to look. 30 if not said.'),
        ];
    }
}
