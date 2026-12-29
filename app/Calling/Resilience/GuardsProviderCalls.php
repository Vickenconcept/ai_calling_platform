<?php

namespace App\Calling\Resilience;

use App\Calling\Exceptions\ProviderException;
use App\Calling\Support\FailureLog;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/** Shared plumbing for HTTP adapters: circuit breaker + uniform error mapping. */
trait GuardsProviderCalls
{
    protected ?CircuitBreaker $breaker = null;

    protected function guard(Closure $callback): mixed
    {
        $breaker = $this->breaker ??= CircuitBreaker::fromConfig();

        return $breaker->run('provider:'.$this->key(), function () use ($callback) {
            try {
                try {
                    return $callback();
                } catch (ConnectionException $e) {
                    // Failing to connect means nothing was sent; losing the answer means it may have been.
                    $lost = str_contains($e->getMessage(), 'cURL error 52') || str_contains($e->getMessage(), 'cURL error 56')
                        || (str_contains($e->getMessage(), 'cURL error 28') && str_contains($e->getMessage(), 'Operation timed out'));

                    throw new ProviderException($this->label().' unreachable: '.$e->getMessage(), true, null, $lost);
                }
            } catch (ProviderException $e) {
                FailureLog::record($e, $this->label());

                throw $e;
            }
        });
    }

    /** @return array<mixed> */
    protected function check(Response $response, string $what): array
    {
        if ($response->failed()) {
            $status = $response->status();
            // 408/429/5xx are worth retrying; other 4xx will fail the same way again.
            $retryable = $status >= 500 || in_array($status, [408, 429], true);

            throw new ProviderException($this->label()." {$what} failed ({$status}): ".mb_substr((string) $response->body(), 0, 300), $retryable, $status, $status === 504);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
