<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HorizonTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_platform_admin_can_see_the_queues(): void
    {
        config(['app.admin_email' => 'boss@example.test']);

        $this->get('/horizon')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
        $this->actingAs(User::factory()->create(['email' => 'boss@example.test']))->get('/horizon')->assertOk();
    }

    public function test_every_queue_the_app_uses_has_a_worker(): void
    {
        $worked = array_merge(...array_values(array_column(config('horizon.defaults'), 'queue')));

        $this->assertEqualsCanonicalizing([...array_values(config('calling.queues')), 'default'], $worked);
    }
}
