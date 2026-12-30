<?php

namespace Tests\Feature\Calling;

use App\Calling\Support\BackgroundWork;
use App\Calling\Tenancy\TenantContext;
use App\Jobs\DispatchDueCampaignsJob;
use App\Models\SystemFailure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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

    public function test_the_admin_is_told_which_half_of_the_background_work_stopped(): void
    {
        config(['app.admin_email' => 'boss@example.com']);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $stopped = fn () => $this->actingAs($admin)->get(route('admin.errors'))->assertOk()->inertiaProps('background.stopped');

        $this->assertSame('scheduler', $stopped());
        BackgroundWork::tick();
        $this->assertSame('worker', $stopped());
        Cache::put(DispatchDueCampaignsJob::LAST_RUN, now()->toIso8601String());
        $this->assertNull($stopped());

        $this->travel(6)->minutes();
        $this->assertSame('scheduler', $stopped());
    }

    public function test_a_failure_says_whose_account_it_was_and_what_was_being_done(): void
    {
        config(['app.admin_email' => 'boss@example.com', 'inertia.ssr.enabled' => false, 'calling.default_telephony_provider' => 'zernio', 'calling.numbers.main_carrier' => 'zernio', 'calling.providers.telephony.zernio.credentials.api_key' => 'z', 'calling.numbers.own_for_all' => true]);
        Http::fake(fn () => Http::response('bad key', 401));
        $user = User::factory()->create(['name' => 'Ngozi']);
        $team = $user->currentTeam;

        // On a page, and in a background job for the same workspace.
        $this->actingAs($user)->post("/{$team->slug}/calling/numbers/search", ['country' => 'US', 'telephony_provider' => 'zernio'])->assertSessionHas('error');
        app(TenantContext::class)->set(null);
        try {
            app(TenantContext::class)->run($team->id, fn () => throw new RuntimeException('Job trouble'));
        } catch (RuntimeException $e) {
            report($e);
        }

        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $failures = collect($this->actingAs($admin)->get(route('admin.errors'))->assertOk()->inertiaProps('failures'))->keyBy(fn ($f) => $f['message'] === 'Job trouble' ? 'job' : 'page');

        $this->assertSame(['Searching numbers to buy', $team->name, 'Ngozi'], [$failures['page']['hits'][0]['action'], $failures['page']['hits'][0]['workspace'], $failures['page']['hits'][0]['person']]);
        $this->assertStringContainsString('refused our key', $failures['page']['advice']);
        $this->assertSame($team->name, $failures['job']['hits'][0]['workspace']);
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
