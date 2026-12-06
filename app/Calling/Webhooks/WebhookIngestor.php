<?php

namespace App\Calling\Webhooks;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VoiceAgentProvider;
use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Jobs\ProcessProviderEventJob;
use App\Models\ProviderEvent;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Webhook front door: verify, store, acknowledge. Nothing slow happens here;
 * processing runs on the webhooks queue. The unique event_key makes provider
 * retries and duplicate deliveries harmless.
 */
class WebhookIngestor
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /** @return 'accepted'|'duplicate'|'invalid_signature'|'invalid_payload' */
    public function receive(ProviderKind $kind, string $providerKey, array $headers, string $rawBody, ?int $teamId = null): string
    {
        $provider = $this->provider($kind, $providerKey, $teamId);

        if (! $provider->verifyWebhook($headers, $rawBody)) {
            return 'invalid_signature';
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return 'invalid_payload';
        }

        $parsed = $provider->parseWebhook($payload);

        try {
            $event = ProviderEvent::create([
                'team_id' => $teamId, 'kind' => $kind->value, 'provider' => $providerKey,
                'event_key' => $parsed->eventKey, 'event_type' => $parsed->type->value, 'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        ProcessProviderEventJob::dispatch($event->id);

        return 'accepted';
    }

    public function provider(ProviderKind $kind, string $key, ?int $teamId): VoiceAgentProvider|TelephonyProvider
    {
        $config = $this->registry->configFor($teamId, $kind, $key);

        return $kind === ProviderKind::VoiceAgent ? $this->registry->voiceAgent($key, $config) : $this->registry->telephony($key, $config);
    }
}
