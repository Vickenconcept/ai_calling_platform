<?php

namespace App\Http\Middleware\Mobile;

use App\Calling\Mobile\MobileError;
use App\Models\MobileRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A phone that was offline may send the same change twice. The second time it gets the first answer and nothing is
 * done again. A change that failed did nothing, so its key is free to try once more.
 */
class OnlyOnce
{
    /** After this long an unanswered request is taken as lost, not as still being worked on. */
    private const WORKING_SECONDS = 90;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($request->isMethodSafe() || ! $key) {
            return $next($request);
        }
        if (strlen($key) > 100) {
            throw new MobileError(400, 'bad_request', 'The Idempotency-Key is too long.');
        }

        $mine = ['user_id' => $request->user()->id, 'key' => $key];
        $fingerprint = hash('sha256', $request->method().' '.$request->path()."\n".$request->getContent());
        $entry = $this->claim($mine, $fingerprint);
        if (! $entry) {
            return $this->repeat($mine, $fingerprint);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $entry->delete();

            throw $e;
        }
        if ($response->isSuccessful()) {
            $entry->update(['status' => $response->getStatusCode(), 'body' => $response->getContent() ?: null]);
        } else {
            $entry->delete();
        }

        return $response;
    }

    /** @param  array{user_id: int, key: string}  $mine */
    private function claim(array $mine, string $fingerprint): ?MobileRequest
    {
        MobileRequest::query()->where($mine)->whereNull('status')->where('created_at', '<', now()->subSeconds(self::WORKING_SECONDS))->delete();
        $new = MobileRequest::query()->insertOrIgnore($mine + ['fingerprint' => $fingerprint, 'created_at' => now(), 'updated_at' => now()]);

        return $new ? MobileRequest::query()->where($mine)->first() : null;
    }

    /** @param  array{user_id: int, key: string}  $mine */
    private function repeat(array $mine, string $fingerprint): Response
    {
        $first = MobileRequest::query()->where($mine)->first();
        if ($first && $first->fingerprint !== $fingerprint) {
            throw new MobileError(409, 'idempotency_conflict', 'That change was already sent with other details.');
        }
        if (! $first || $first->status === null) {
            throw new MobileError(503, 'unavailable', 'Still working on that. Try again in a moment.', retryAfter: 3);
        }

        return response($first->body ?? '', $first->status, $first->body ? ['Content-Type' => 'application/json'] : []);
    }
}
