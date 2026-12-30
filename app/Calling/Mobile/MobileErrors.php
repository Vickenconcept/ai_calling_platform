<?php

namespace App\Calling\Mobile;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Writes every failure under /api/mobile/v1 in the one shape the phone app reads. */
class MobileErrors
{
    public static function render(Throwable $e): JsonResponse
    {
        if ($e instanceof MobileError) {
            return self::json($e->status, $e->error, $e->getMessage(), details: $e->details, retryAfter: $e->retryAfter);
        }
        if ($e instanceof ValidationException) {
            $fields = array_map(fn (array $messages): string => (string) $messages[0], $e->errors());

            return self::json(422, 'validation_failed', count($fields) === 1 ? (string) reset($fields) : 'Check the highlighted fields.', $fields);
        }
        if ($e instanceof AuthenticationException) {
            return self::json(401, 'token_invalid', 'Sign in again.');
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        [$code, $message] = match (true) {
            $status === 401 => ['token_invalid', 'Sign in again.'],
            $status === 403 => ['forbidden', 'You are not allowed to do that.'],
            $status === 404, $status === 405 => ['not_found', 'We could not find that.'],
            $status === 429 => ['rate_limited', 'Too many tries. Wait a moment and try again.'],
            $status === 503 => ['unavailable', 'We are doing some work on the service. Try again in a few minutes.'],
            $status >= 400 && $status < 500 => ['bad_request', 'That request could not be read.'],
            default => ['server_error', 'Something went wrong on our side. Try again.'],
        };
        $retryAfter = $e instanceof HttpExceptionInterface ? ($e->getHeaders()['Retry-After'] ?? null) : null;

        return self::json($status, $code, $message, retryAfter: $retryAfter !== null ? (int) $retryAfter : null);
    }

    /**
     * @param  array<string, string>|null  $fields
     * @param  array<string, mixed>|null  $details
     */
    private static function json(int $status, string $code, string $message, ?array $fields = null, ?array $details = null, ?int $retryAfter = null): JsonResponse
    {
        return response()->json(['error' => [
            'code' => $code,
            'message' => $message,
            'fields' => $fields,
            'details' => $details,
            'requestId' => 'req_'.Str::ulid(),
        ]], $status, $retryAfter !== null ? ['Retry-After' => $retryAfter] : []);
    }
}
