<?php

namespace App\Calling\Resilience;

use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderUnavailable;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Per-provider circuit breaker (cache-backed, so it is shared by all workers).
 * After `threshold` consecutive retryable failures the circuit opens for
 * `openSeconds`; calls fail fast with ProviderUnavailable instead of piling
 * onto a struggling vendor, then one trial call is let through (half-open).
 */
class CircuitBreaker
{
    public function __construct(
        private readonly int $threshold = 5,
        private readonly int $openSeconds = 60,
        private ?Repository $cache = null,
    ) {
        $this->cache ??= Cache::store();
    }

    public static function fromConfig(): self
    {
        return new self((int) config('calling.circuit.threshold', 5), (int) config('calling.circuit.open_seconds', 60));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(string $name, Closure $callback): mixed
    {
        if ($this->isOpen($name)) {
            throw new ProviderUnavailable($name, $this->retryAfter($name));
        }

        try {
            $result = $callback();
        } catch (ProviderException $e) {
            // A 4xx is our mistake, not the vendor being down: it must not trip the circuit.
            if ($e->retryable) {
                $this->recordFailure($name);
            }

            throw $e;
        }

        $this->recordSuccess($name);

        return $result;
    }

    public function isOpen(string $name): bool
    {
        return (int) $this->cache->get($this->key($name, 'open_until'), 0) > time();
    }

    public function retryAfter(string $name): int
    {
        return max(1, (int) $this->cache->get($this->key($name, 'open_until'), 0) - time());
    }

    public function recordFailure(string $name): void
    {
        $failures = (int) $this->cache->get($this->key($name, 'failures'), 0) + 1;
        $this->cache->put($this->key($name, 'failures'), $failures, now()->addMinutes(10));

        if ($failures >= $this->threshold) {
            $this->cache->put($this->key($name, 'open_until'), time() + $this->openSeconds, now()->addSeconds($this->openSeconds + 5));
            // Half-open afterwards: one more failure re-opens it straight away.
            $this->cache->put($this->key($name, 'failures'), $this->threshold - 1, now()->addMinutes(10));
        }
    }

    public function recordSuccess(string $name): void
    {
        $this->cache->forget($this->key($name, 'failures'));
        $this->cache->forget($this->key($name, 'open_until'));
    }

    private function key(string $name, string $part): string
    {
        return "calling:circuit:{$name}:{$part}";
    }
}
