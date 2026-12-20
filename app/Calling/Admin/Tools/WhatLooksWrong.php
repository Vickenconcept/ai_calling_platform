<?php

namespace App\Calling\Admin\Tools;

use App\Calling\Admin\AdminCallLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class WhatLooksWrong implements Tool
{
    public function __construct(private readonly AdminCallLookup $lookup) {}

    public function description(): string
    {
        return 'The things the platform has flagged as odd: spikes in calls, the same number called repeatedly, people called after asking to stop, workspaces whose calls mostly fail.';
    }

    public function handle(Request $request): string
    {
        return (string) json_encode($this->lookup->flags());
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
