<?php

namespace App\Calling\Enums;

enum CallOutcome: string
{
    case Interested = 'interested';
    case NotInterested = 'not_interested';
    case CallbackRequested = 'callback_requested';
    case AppointmentBooked = 'appointment_booked';
    case OptedOut = 'opted_out';
    case WrongNumber = 'wrong_number';
    case NoAnswer = 'no_answer';
    case Voicemail = 'voicemail';
    case Failed = 'failed';

    /** Outcomes after which the contact is never retried. */
    public function isTerminalForContact(): bool
    {
        return in_array($this, [self::Interested, self::NotInterested, self::AppointmentBooked, self::OptedOut, self::WrongNumber], true);
    }
}
