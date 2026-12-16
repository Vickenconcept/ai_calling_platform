<?php

namespace App\Calling\Data;

/** Everything a voice-agent provider needs to dial out through a carrier number over SIP. */
final readonly class SipTrunk
{
    public function __construct(
        public string $terminationUri,
        public ?string $username = null,
        public ?string $password = null,
        public string $transport = 'TCP',
        public ?string $reference = null,
    ) {}
}
