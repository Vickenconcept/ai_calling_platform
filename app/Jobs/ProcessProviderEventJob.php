<?php

namespace App\Jobs;

use App\Calling\Calls\CallEventProcessor;
use App\Calling\Enums\ProviderKind;
use App\Calling\Webhooks\WebhookIngestor;
use App\Models\ProviderEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessProviderEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public int $eventId)
    {
        $this->onQueue(config('calling.queues.webhooks'));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(WebhookIngestor $ingestor, CallEventProcessor $processor): void
    {
        $event = ProviderEvent::find($this->eventId);
        if (! $event || $event->status === 'processed') {
            return;
        }

        try {
            $provider = $ingestor->provider(ProviderKind::from($event->kind), $event->provider, $event->team_id);
            $processor->process($provider->parseWebhook((array) $event->payload), $event->team_id);
        } catch (Throwable $e) {
            $event->forceFill(['status' => 'failed', 'attempts' => $event->attempts + 1, 'error' => mb_substr($e->getMessage(), 0, 500)])->save();

            throw $e;
        }

        $event->forceFill(['status' => 'processed', 'processed_at' => now(), 'error' => null])->save();
    }
}
