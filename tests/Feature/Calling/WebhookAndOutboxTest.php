<?php

namespace Tests\Feature\Calling;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Billing\Credits;
use App\Calling\Billing\RecordCallUsage;
use App\Calling\Insights\QueueCallAnalysis;
use App\Calling\Outbox\NotifyCallCompleted;
use App\Calling\Outbox\OutboxDispatcher;
use App\Calling\Outbox\OutboxHandler;
use App\Models\Call;
use App\Models\OutboxMessage;
use App\Models\ProviderEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WebhookAndOutboxTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    private function dialedCall($team, array $attrs = []): Call
    {
        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'idempotency_key' => uniqid(), 'to_number' => '+2348030000001', 'status' => 'dialing', 'provider_call_id' => 'fake-call-1',
        ]);
    }

    public function test_invalid_signature_is_rejected_and_nothing_is_stored(): void
    {
        $this->postJson('/webhooks/voice/fake', ['event' => 'ended', 'call_id' => 'x'], ['X-Fake-Signature' => 'invalid'])->assertUnauthorized();

        $this->assertDatabaseCount('provider_events', 0);
    }

    public function test_unknown_provider_is_a_404_and_bad_json_a_422(): void
    {
        $this->postJson('/webhooks/voice/nope', [])->assertNotFound();
        $this->call('POST', '/webhooks/voice/fake', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertStatus(422);
    }

    public function test_duplicate_deliveries_are_acknowledged_but_processed_once(): void
    {
        [, $team] = $this->tenant();
        $this->dialedCall($team);
        $payload = ['event' => 'ended', 'call_id' => 'fake-call-1', 'duration' => 90, 'disconnection_reason' => 'no_answer'];

        $this->postJson('/webhooks/voice/fake', $payload)->assertOk()->assertJson(['status' => 'accepted']);
        $this->postJson('/webhooks/voice/fake', $payload)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertDatabaseCount('provider_events', 1);
        $this->assertSame('processed', ProviderEvent::first()->status);
        $this->assertDatabaseCount('outbox_messages', 1);
    }

    public function test_a_full_call_lifecycle_updates_the_call_and_bills_through_the_outbox(): void
    {
        [, $team] = $this->tenant();
        $this->grantCredit($team, 1000);
        $call = $this->dialedCall($team);

        $this->postJson('/webhooks/voice/fake', ['event' => 'started', 'call_id' => 'fake-call-1'])->assertOk();
        $this->assertSame('in_progress', $call->fresh()->status);

        // Ended with a real conversation: waits for the analysis.
        $this->postJson('/webhooks/voice/fake', [
            'event' => 'ended', 'call_id' => 'fake-call-1', 'duration' => 61, 'disconnection_reason' => 'user_hangup',
            'transcript' => [['role' => 'agent', 'content' => 'Hello'], ['role' => 'user', 'content' => 'Yes please']],
        ])->assertOk();
        $this->assertNull($call->fresh()->outcome);
        $this->assertStringContainsString('User: Yes please', $call->fresh()->transcript);

        $this->postJson('/webhooks/voice/fake', [
            'event' => 'analyzed', 'call_id' => 'fake-call-1', 'duration' => 61, 'summary' => 'Wants a demo',
            'analysis' => ['interested' => true, 'interest_score' => 85],
            'transcript' => [['role' => 'agent', 'content' => 'Hello']],
        ])->assertOk();

        $call->refresh();
        $this->assertSame(['completed', 'interested', 85], [$call->status, $call->outcome, $call->interest_score]);
        $this->assertSame('Wants a demo', $call->summary);

        // Billing happens via the outbox, not inline in the webhook.
        $this->assertSame(1000, app(Credits::class)->balanceCents($team->id));
        app(OutboxDispatcher::class)->dispatchPending();
        $this->assertSame(1000 - 2 * 15, app(Credits::class)->balanceCents($team->id), '61s is 2 started minutes at 15c');
    }

    public function test_outbox_redelivery_is_idempotent_and_failing_handlers_do_not_block_billing(): void
    {
        [, $team] = $this->tenant();
        $this->grantCredit($team, 1000);
        $call = $this->dialedCall($team, ['duration_seconds' => 30]);
        $message = OutboxMessage::create(['team_id' => $team->id, 'topic' => 'call.completed', 'payload' => ['call_id' => $call->id], 'available_at' => now()]);

        // Notification handler explodes; billing still goes through.
        app()->bind(NotifyCallCompleted::class, fn () => new class implements OutboxHandler
        {
            public function handle(array $payload, ?int $teamId): void
            {
                throw new \RuntimeException('smtp down');
            }
        });

        $dispatcher = app(OutboxDispatcher::class);
        $dispatcher->deliver($message);
        $message->refresh();

        $this->assertNull($message->dispatched_at);
        $this->assertStringContainsString('smtp down', $message->last_error);
        $this->assertSame([RecordCallUsage::class, QueueCallAnalysis::class], $message->delivered_to);
        $this->assertTrue($message->available_at->isFuture(), 'retry is delayed with backoff');
        $this->assertSame(1000 - 15, app(Credits::class)->balanceCents($team->id));

        // Retry once the notifier recovers: billing is not run again.
        app()->forgetInstance(NotifyCallCompleted::class);
        app()->bind(NotifyCallCompleted::class, fn () => new NotifyCallCompleted(app(AppAlerts::class)));
        $dispatcher->deliver($message->fresh());

        $this->assertNotNull($message->fresh()->dispatched_at);
        $this->assertSame(1000 - 15, app(Credits::class)->balanceCents($team->id));
    }

    public function test_events_for_unknown_calls_are_stored_and_ignored(): void
    {
        $this->postJson('/webhooks/voice/fake', ['event' => 'ended', 'call_id' => 'someone-elses'])->assertOk();

        $this->assertDatabaseCount('provider_events', 1);
        $this->assertDatabaseCount('outbox_messages', 0);
    }
}
