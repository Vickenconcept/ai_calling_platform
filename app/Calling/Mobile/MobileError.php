<?php

namespace App\Calling\Mobile;

use RuntimeException;

/** An answer the phone app knows what to do with. The code is for the app, the message for the person. */
class MobileError extends RuntimeException
{
    /** @param  array<string, mixed>|null  $details */
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        string $message,
        public readonly ?array $details = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function state(string $message): self
    {
        return new self(409, 'invalid_state', $message);
    }

    public static function unavailable(string $message): self
    {
        return new self(503, 'unavailable', $message);
    }

    /** Expected answers are not faults, so they stay off the Errors page. */
    public function report(): bool
    {
        return true;
    }
}
