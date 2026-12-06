<?php

namespace App\Calling\Calls;

use App\Calling\Data\CallState;
use App\Calling\Enums\CallOutcome;

/** Decides the business outcome of a call from the provider's neutral CallState. */
class OutcomeResolver
{
    /**
     * Returns null when the call is over but the analysis has not arrived yet.
     */
    public function resolve(CallState $state, bool $analysed): ?CallOutcome
    {
        $reason = strtolower((string) $state->disconnectionReason);

        if (str_contains($reason, 'voicemail')) {
            return CallOutcome::Voicemail;
        }
        if (str_contains($reason, 'no_answer') || str_contains($reason, 'no-answer') || str_contains($reason, 'busy') || str_contains($reason, 'dial_no_answer')) {
            return CallOutcome::NoAnswer;
        }
        if (str_contains($reason, 'error') || str_contains($reason, 'dial_failed') || str_contains($reason, 'failed')) {
            return CallOutcome::Failed;
        }
        if ($state->durationSeconds !== null && $state->durationSeconds < 5 && $state->transcript === []) {
            return CallOutcome::NoAnswer;
        }

        $a = $state->analysis;
        if (! $analysed && $a === []) {
            return null;
        }
        if (! empty($a['opted_out'])) {
            return CallOutcome::OptedOut;
        }
        if (! empty($a['wrong_number'])) {
            return CallOutcome::WrongNumber;
        }
        if (! empty($a['appointment_requested'])) {
            return CallOutcome::AppointmentBooked;
        }
        if (! empty($a['callback_requested'])) {
            return CallOutcome::CallbackRequested;
        }
        if (! empty($a['interested'])) {
            return CallOutcome::Interested;
        }

        return CallOutcome::NotInterested;
    }
}
