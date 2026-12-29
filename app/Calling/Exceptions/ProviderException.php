<?php

namespace App\Calling\Exceptions;

use RuntimeException;

/**
 * A vendor call failed. `retryable` tells the queue whether trying again can help. `unconfirmed` means the request
 * was sent and no answer came: it may have been carried out, so something like dialing must not simply be repeated.
 */
class ProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true, public readonly ?int $status = null, public readonly bool $unconfirmed = false)
    {
        parent::__construct($message);
    }
}
