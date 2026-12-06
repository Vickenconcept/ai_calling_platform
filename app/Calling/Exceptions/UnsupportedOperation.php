<?php

namespace App\Calling\Exceptions;

use LogicException;

class UnsupportedOperation extends LogicException
{
    public static function for(string $provider, string $operation): self
    {
        return new self("{$provider} does not support: {$operation}");
    }
}
