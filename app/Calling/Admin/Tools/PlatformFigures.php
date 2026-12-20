<?php

namespace App\Calling\Admin\Tools;

use App\Calling\Admin\AdminCallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class PlatformFigures implements Tool
{
    public function __construct(private readonly AdminCallLookup $lookup) {}

    public function description(): string
    {
        return 'Call totals (calls, minutes, answered, no answer, failed, opted out, test calls), how many calls ended each way (interested, not interested, no answer and so on), and the busiest workspaces, for a number of days back.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->figures((int) ($request['days'] ?? 7)));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->description('How far back to look. 7 if not said.'),
        ];
    }
}
