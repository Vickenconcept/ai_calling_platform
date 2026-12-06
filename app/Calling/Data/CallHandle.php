<?php

namespace App\Calling\Data;

final readonly class CallHandle
{
    public function __construct(public string $callId) {}
}
