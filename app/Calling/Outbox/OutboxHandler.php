<?php

namespace App\Calling\Outbox;

interface OutboxHandler
{
    /**
     * Must be idempotent: a handler can run again after a partial failure.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload, ?int $teamId): void;
}
