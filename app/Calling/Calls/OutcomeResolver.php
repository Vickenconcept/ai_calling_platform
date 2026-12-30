<?php

namespace App\Calling\Calls;

use App\Calling\Data\CallState;
use App\Calling\Enums\CallOutcome;

/** Decides the business outcome of a call from the provider's neutral CallState. */
class OutcomeResolver
{
    /** A hang-up later than this is taken as an answer. */
    private const EARLY_SECONDS = 20;

    /** More words than this is a conversation. */
    private const FEW_WORDS = 4;

    /** Said by someone who does not want the call. They are never treated as cut short. */
    private const REFUSALS = ['no', 'nope', 'nah', 'not', 'never', 'stop', "don't", 'dont', 'busy', 'remove', 'wrong', 'leave', 'thanks', 'non', 'nein', 'rara', 'mba', 'hapana', "a'a"];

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

        return $this->hungUpEarly($state, $reason) ? CallOutcome::HungUp : CallOutcome::NotInterested;
    }

    /** They hung up at the start having said next to nothing, so we do not know what they think. */
    private function hungUpEarly(CallState $state, string $reason): bool
    {
        if (! in_array($reason, ['user_hangup', 'hangup'], true) || $state->durationSeconds === null || $state->durationSeconds >= self::EARLY_SECONDS) {
            return false;
        }
        $said = collect($state->transcript)->where('role', 'user')->pluck('content')->implode(' ');
        // The service writes "(unintelligible audio)" for what it could not hear.
        $said = str_replace('’', "'", mb_strtolower((string) preg_replace('/\([^)]*\)/', ' ', $said)));
        $words = preg_split("/[^\p{L}\p{M}']+/u", $said, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count($words) <= self::FEW_WORDS && array_intersect($words, self::REFUSALS) === [];
    }
}
