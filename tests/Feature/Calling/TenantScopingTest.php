<?php

namespace Tests\Feature\Calling;

use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantScopingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    public function test_queries_only_see_the_current_tenants_rows(): void
    {
        [, $a] = $this->tenant();
        [, $b] = $this->tenant();
        $this->agent($a, ['name' => 'A agent']);
        $this->agent($b, ['name' => 'B agent']);

        $ctx = app(TenantContext::class);
        $ctx->set($a->id);
        $this->assertSame(['A agent'], Agent::query()->pluck('name')->all());
        $ctx->set($b->id);
        $this->assertSame(['B agent'], Agent::query()->pluck('name')->all());
        $ctx->set(null);
        $this->assertCount(2, Agent::query()->get());
    }

    public function test_new_rows_get_the_tenant_id_automatically(): void
    {
        [, $a] = $this->tenant();

        $contact = app(TenantContext::class)->run($a->id, fn () => Contact::create(['phone_e164' => '+2348030000001']));

        $this->assertSame($a->id, $contact->team_id);
    }

    public function test_creating_a_row_for_another_tenant_is_refused(): void
    {
        [, $a] = $this->tenant();
        [, $b] = $this->tenant();

        $this->expectException(LogicException::class);
        app(TenantContext::class)->run($a->id, fn () => Contact::create(['team_id' => $b->id, 'phone_e164' => '+2348030000001']));
    }

    public function test_a_row_without_any_tenant_cannot_be_created(): void
    {
        $this->expectException(LogicException::class);
        Contact::create(['phone_e164' => '+2348030000001']);
    }

    public function test_context_is_restored_after_run(): void
    {
        [, $a] = $this->tenant();
        $ctx = app(TenantContext::class);
        $ctx->set(null);
        $ctx->run($a->id, fn () => $this->assertSame($a->id, $ctx->id()));
        $this->assertNull($ctx->id());
    }

    public function test_the_same_phone_number_can_exist_in_two_tenants(): void
    {
        [, $a] = $this->tenant();
        [, $b] = $this->tenant();
        $this->contact($a, ['phone_e164' => '+2348031111111']);
        $this->contact($b, ['phone_e164' => '+2348031111111']);

        $this->assertSame(2, Contact::withoutGlobalScopes()->where('phone_e164', '+2348031111111')->count());
    }

    public function test_http_requests_cannot_reach_another_tenants_records(): void
    {
        [$userA, $a] = $this->tenant();
        [, $b] = $this->tenant();
        $foreign = $this->agent($b);

        // Own agent list shows nothing from B.
        $this->actingAs($userA)->get("/{$a->slug}/calling/agents")->assertOk()
            ->assertInertia(fn ($page) => $page->has('agents', 0));

        // B's id inside A's workspace resolves to nothing (scoped route binding).
        $this->actingAs($userA)->post("/{$a->slug}/calling/agents/{$foreign->id}/publish")->assertNotFound();
        $this->actingAs($userA)->delete("/{$a->slug}/calling/agents/{$foreign->id}")->assertNotFound();

        // And A cannot use B's workspace URL at all.
        $this->actingAs($userA)->get("/{$b->slug}/calling/agents")->assertForbidden();
        $this->assertNotNull(Agent::withoutGlobalScopes()->find($foreign->id));
    }

    public function test_a_campaign_cannot_use_another_tenants_agent_or_number(): void
    {
        [$userA, $a] = $this->tenant();
        [, $b] = $this->tenant();
        $foreignAgent = $this->agent($b);
        $foreignNumber = $this->number($b);

        $this->actingAs($userA)->post("/{$a->slug}/calling/campaigns", [
            'name' => 'x', 'agent_id' => $foreignAgent->id, 'phone_number_id' => $foreignNumber->id, 'timezone' => 'Africa/Lagos',
            'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00', 'calling_days' => [1], 'max_concurrent' => 1,
            'daily_call_limit' => 10, 'calls_per_minute' => 1, 'max_attempts' => 1, 'retry_interval_minutes' => 60,
        ])->assertNotFound();
    }
}
