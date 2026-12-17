<?php

namespace Tests\Feature\Calling;

use App\Models\SystemFailure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class FailureLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_fault_is_counted_once_and_returns_after_being_marked_fixed(): void
    {
        // Made on one line, as one fault in the app would be.
        $fail = fn (int $order) => report(new RuntimeException("Order {$order} failed"));
        $fail(1);
        $fail(2);
        $failure = SystemFailure::query()->sole();
        $this->assertSame(2, $failure->times);

        $failure->update(['resolved_at' => now()]);
        $fail(3);

        $this->assertNull($failure->refresh()->resolved_at);
    }

    public function test_only_the_admin_sees_the_errors_page(): void
    {
        config(['app.admin_email' => 'boss@example.com']);
        $failure = SystemFailure::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('admin.errors'))->assertNotFound();

        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $this->actingAs($admin)->get(route('admin.errors'))
            ->assertInertia(fn ($page) => $page->component('admin/Errors')->where('failures.0.part', 'Payments'));
        $this->actingAs($admin)->put(route('admin.errors.resolve', $failure))->assertSessionHasNoErrors();
        $this->assertNotNull($failure->refresh()->resolved_at);
    }
}
