<?php

namespace App\Calling\Enums;

enum ConsentStatus: string
{
    case Unknown = 'unknown';
    case Granted = 'granted';
    case Revoked = 'revoked';
}
