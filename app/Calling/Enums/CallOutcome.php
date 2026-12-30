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
    /** Picked up, then left before a conversation began. They are tried again. */
    case HungUp = 'hung_up';
    case NoAnswer = 'no_answer';
    case Voicemail = 'voicemail';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::CallbackRequested => 'Asked for a callback',
            self::AppointmentBooked => 'Booked an appointment',
            self::OptedOut => 'Asked not to be called',
            self::HungUp => 'Hung up early',
            self::NoAnswer => 'Did not pick up',
            self::Failed => 'Did not connect',
            default => ucfirst(str_replace('_', ' ', $this->value)),
        };
    }

    /** Outcomes after which the contact is never retried. */
    public function isTerminalForContact(): bool
    {
        return in_array($this, [self::Interested, self::NotInterested, self::AppointmentBooked, self::OptedOut, self::WrongNumber], true);
    }
}
