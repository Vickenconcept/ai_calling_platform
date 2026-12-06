<?php

namespace App\Calling\Enums;

/** Provider-neutral call events. Adapters translate their own vocabulary into these. */
enum CallEventType: string
{
    case Started = 'started';
    case Ended = 'ended';
    case Analyzed = 'analyzed';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
