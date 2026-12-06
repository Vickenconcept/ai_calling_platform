<?php

namespace App\Calling\Exceptions;

/** The circuit breaker for this provider is open: fail fast, do not hit the vendor. */
class ProviderUnavailable extends ProviderException
{
    public function __construct(string $provider, public readonly int $retryAfterSeconds = 60)
    {
        parent::__construct("{$provider} is temporarily unavailable (circuit open)", true);
    }
}
