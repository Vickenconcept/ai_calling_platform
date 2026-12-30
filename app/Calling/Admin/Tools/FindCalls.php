<?php

namespace App\Calling\Admin\Tools;

use App\Calling\Admin\AdminCallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class FindCalls implements Tool
{
    public function __construct(private readonly AdminCallLookup $lookup) {}

    public function description(): string
    {
        return 'Finds calls, newest first, by a word or phone number, an outcome, whether someone answered, and how many days back. With nothing filled in it lists the latest calls. Returns call numbers, the workspace, who was called, whether it was answered, the outcome and a summary. Follow up with read_any_call to see what was said.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->search($request['words'] ?? null, $request['outcome'] ?? null, (int) ($request['days'] ?? 7), (bool) ($request['answered_only'] ?? false)));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'words' => $schema->string()->description('A word, topic or phone number to look for. Empty for any.'),
            'outcome' => $schema->string()->enum(['interested', 'not_interested', 'callback_requested', 'appointment_booked', 'opted_out', 'wrong_number', 'hung_up', 'no_answer', 'voicemail', 'failed']),
            'answered_only' => $schema->boolean()->description('True to list only calls where a person picked up and spoke.'),
            'days' => $schema->integer()->description('How far back to look. 7 if not said.'),
        ];
    }
}
