<?php

namespace App\Jobs;

use App\Calling\Calls\CallPlacer;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderUnavailable;
use App\Models\Call;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PlaceCallJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public int $callId)
    {
        $this->onQueue(config('calling.queues.voice'));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(CallPlacer $placer): void
    {
        $call = Call::withoutGlobalScopes()->find($this->callId);
        if (! $call) {
            return;
        }

        try {
            $placer->place($call);
        } catch (ProviderUnavailable $e) {
            // Circuit open: wait it out instead of burning attempts against a vendor that is down.
            $this->release($e->retryAfterSeconds);
        } catch (ProviderException $e) {
            // The person may already be ringing: dialing again could call them twice.
            if (! $e->retryable || $e->unconfirmed) {
                $this->fail($e);

                return;
            }
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        report($e); // A job that gives up by itself is not reported by the queue.
        $call = Call::withoutGlobalScopes()->find($this->callId);
        if ($call && $call->status === 'queued' && ! $call->provider_call_id) {
            if ($e instanceof ProviderException && $e->unconfirmed) {
                app(CallPlacer::class)->markUnconfirmed($call, $e->getMessage());
            } else {
                app(CallPlacer::class)->markNeverDispatched($call, $e->getMessage());
            }
        }
    }
}
