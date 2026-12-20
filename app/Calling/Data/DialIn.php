<?php

namespace App\Calling\Data;

/** A call the voice service is waiting for: the carrier must dial this SIP address to reach the agent. */
final readonly class DialIn
{
    public function __construct(public string $callId, public string $sipUri) {}
}
