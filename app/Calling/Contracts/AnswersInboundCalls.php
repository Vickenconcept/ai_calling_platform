<?php

namespace App\Calling\Contracts;

use App\Calling\Exceptions\ProviderException;

/**
 * A voice service that asks us, as a call arrives, which agent should answer and what to tell it about the
 * caller. Without it a number has one fixed answering agent, which cannot work for a number many workspaces share.
 */
interface AnswersInboundCalls
{
    /** Whether the request really came from the service. */
    public function verifyInboundRequest(array $headers, string $rawBody): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{call_id: string, from: string, to: string}|null null when it is not an incoming-call request
     */
    public function parseInboundRequest(array $payload): ?array;

    /**
     * What to answer with. A null agent id keeps the number's own answering agent.
     *
     * @param  array<string, string>  $variables  facts about the caller, available to the agent's prompt
     * @return array<string, mixed>
     */
    public function inboundAnswer(?string $agentId, array $variables): array;

    /**
     * Tells the service where to ask. A null address stops it asking.
     *
     * @throws ProviderException
     */
    public function setInboundWebhook(string $e164, ?string $url): void;
}
