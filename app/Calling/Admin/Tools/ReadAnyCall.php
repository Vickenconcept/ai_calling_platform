<?php

namespace App\Calling\Admin\Tools;

use App\Calling\Admin\AdminCallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadAnyCall implements Tool
{
    public function __construct(private readonly AdminCallLookup $lookup) {}

    public function description(): string
    {
        return 'Reads one call in full: who was called, the outcome, a summary and the transcript.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->read((int) $request['call']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'call' => $schema->integer()->description('The call number.')->required(),
        ];
    }
}
