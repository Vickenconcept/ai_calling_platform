<?php

namespace App\Calling\Support;

use Illuminate\Support\Str;

/** Why a failure most likely happened and what to do about it, in plain words. Null when there is nothing useful to say. */
class FailureAdvice
{
    public static function for(string $message): ?string
    {
        $text = Str::lower($message);

        return match (true) {
            Str::contains($text, ['(401)', '(403)', 'invalid api key', 'authentication is invalid', 'unauthorized']) => 'The service refused our key. Check its keys in the server settings.',
            Str::contains($text, ['(402)', 'insufficient', 'not enough balance', 'quota']) => 'Our account with this service is out of money or quota. Top it up.',
            Str::contains($text, ['(429)', 'rate limit', 'too many requests']) => 'The service asked us to slow down. It clears by itself; if it keeps coming back, ask them for a higher limit.',
            Str::contains($text, ['unreachable', 'could not connect', 'could not be reached', 'curl error', 'timed out']) => 'The service could not be reached. It is their outage or our internet connection. It is tried again by itself.',
            Str::contains($text, 'circuit open') => 'The service failed several times in a row, so it is being left alone for a minute.',
            Str::contains($text, 'database is locked') => 'Too much is using the SQLite file at once. Use MySQL or PostgreSQL on the live server.',
            Str::contains($text, ['no such table', 'no such column', 'has no column', "doesn't exist", 'unknown column']) => 'The database is behind the code. Run the migrations.',
            preg_match('/failed \(5\d\d\)/', $text) === 1 => 'The service had a problem of its own. It is tried again by itself.',
            preg_match('/failed \((400|404|409|422)\)/', $text) === 1 => 'The service did not accept what we sent. The message says which part.',
            Str::contains($text, ['not configured', 'no api key', 'keys']) => 'This service has no keys yet. Add them to the server settings.',
            default => null,
        };
    }
}
