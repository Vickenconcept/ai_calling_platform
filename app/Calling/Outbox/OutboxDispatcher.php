<?php

namespace App\Calling\Outbox;

use App\Calling\Tenancy\TenantContext;
use App\Models\OutboxMessage;
use Throwable;

/**
 * Delivers outbox messages to their handlers. Each handler is tracked
 * separately, so a failing notifier is retried (with backoff) without
 * re-running billing, and never blocks it.
 */
class OutboxDispatcher
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function dispatchPending(int $limit = 100): int
    {
        $done = 0;

        OutboxMessage::query()
            ->whereNull('dispatched_at')->where('available_at', '<=', now())->where('attempts', '<', 10)
            ->orderBy('id')->limit($limit)->get()
            ->each(function (OutboxMessage $m) use (&$done) {
                $this->deliver($m);
                $done += $m->dispatched_at ? 1 : 0;
            });

        return $done;
    }

    public function deliver(OutboxMessage $message): void
    {
        $handlers = (array) (config('calling.outbox_handlers', [])[$message->topic] ?? []);
        $delivered = (array) $message->delivered_to;
        $errors = [];

        foreach ($handlers as $class) {
            if (in_array($class, $delivered, true)) {
                continue;
            }
            try {
                $run = fn () => app($class)->handle((array) $message->payload, $message->team_id);
                $message->team_id ? $this->tenant->run($message->team_id, $run) : $run();
                $delivered[] = $class;
            } catch (Throwable $e) {
                $errors[] = class_basename($class).': '.$e->getMessage();
            }
        }

        $message->delivered_to = $delivered;
        $message->attempts++;
        if ($errors === []) {
            $message->dispatched_at = now();
            $message->last_error = null;
        } else {
            $message->last_error = mb_substr(implode('; ', $errors), 0, 500);
            $message->available_at = now()->addSeconds(min(3600, 30 * (2 ** $message->attempts)));
        }
        $message->save();
    }
}
