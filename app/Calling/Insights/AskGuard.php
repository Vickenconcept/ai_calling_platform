<?php

namespace App\Calling\Insights;

use App\Calling\Support\FailureLog;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

/**
 * Runs one question to the assistant. A hiccup is tried once more before giving up, every failure is
 * recorded for the admin's Errors page, and the person is told in plain words what happened.
 */
class AskGuard
{
    /** @param  Closure(): void  $ask */
    public static function run(Closure $ask): void
    {
        try {
            try {
                $ask();
            } catch (Throwable $e) {
                if (! self::passing($e)) {
                    throw $e;
                }
                usleep(800_000);
                $ask();
            }
        } catch (Throwable $e) {
            FailureLog::record($e, 'Ask your calls');
            report($e);

            throw ValidationException::withMessages(['question' => self::words($e)]);
        }
    }

    /** A failure that often goes away when the same thing is asked again. */
    private static function passing(Throwable $e): bool
    {
        return $e instanceof ProviderConnectionException || $e instanceof ProviderOverloadedException || $e instanceof RateLimitedException
            || ($e instanceof QueryException && str_contains($e->getMessage(), 'locked'));
    }

    private static function words(Throwable $e): string
    {
        return match (true) {
            $e instanceof ProviderConnectionException => 'Could not reach the AI service. Check the internet connection and send it again.',
            $e instanceof ProviderOverloadedException, $e instanceof RateLimitedException, $e instanceof QueryException => 'The assistant is busy right now. Try again in a minute.',
            $e instanceof InsufficientCreditsException, $e instanceof InvalidApiKeyException => 'The assistant is not available at the moment. The platform team has been told.',
            default => 'No answer just now. Try again in a minute, or ask it a little more simply.',
        };
    }
}
