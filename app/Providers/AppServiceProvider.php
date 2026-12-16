<?php

namespace App\Providers;

use App\Calling\Support\PlatformSettings;
use App\Models\ApiToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureApiAuth();
        PlatformSettings::apply();
        // Long-running workers pick up changes made in the admin page.
        Queue::before(fn () => PlatformSettings::apply());
        $this->configureDevWorker();
    }

    /** The mobile API signs in with a bearer token (see App\Models\ApiToken). */
    protected function configureApiAuth(): void
    {
        Auth::viaRequest('api-token', function (Request $request) {
            $token = ApiToken::findValid($request->bearerToken());
            if (! $token) {
                return null;
            }
            if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
                $token->forceFill(['last_used_at' => now()])->save();
            }

            return $token->user?->suspended_at ? null : $token->user;
        });
    }

    /** `composer run dev` also works the calling queues, so nothing has to be started by hand. */
    protected function configureDevWorker(): void
    {
        $queues = implode(',', [...array_values((array) config('calling.queues')), 'default']);

        DevCommands::artisan("queue:listen --tries=1 --timeout=0 --queue={$queues}", 'queue');
        // Without the scheduler nothing billed, read or campaigned ever leaves the outbox.
        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
