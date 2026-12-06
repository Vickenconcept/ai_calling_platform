<?php

namespace App\Calling\Enums;

enum CallStatus: string
{
    case Queued = 'queued';
    case Dialing = 'dialing';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function active(): array
    {
        return [self::Queued->value, self::Dialing->value, self::InProgress->value];
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Cancelled], true);
    }
}
