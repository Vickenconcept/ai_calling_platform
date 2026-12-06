<?php

namespace App\Calling\Outbox;

use App\Models\OutboxMessage;

class Outbox
{
    /**
     * Record an event. Call inside the same DB transaction as the state change so
     * the event exists if and only if the change committed.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function publish(string $topic, array $payload, ?int $teamId = null): OutboxMessage
    {
        return OutboxMessage::create(['team_id' => $teamId, 'topic' => $topic, 'payload' => $payload, 'available_at' => now()]);
    }
}
