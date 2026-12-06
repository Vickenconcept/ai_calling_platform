<?php

namespace App\Calling\Exceptions;

use RuntimeException;

/** A vendor call failed. `retryable` tells the queue whether trying again can help. */
class ProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
