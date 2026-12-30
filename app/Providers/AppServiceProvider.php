<?php

namespace App\Providers;

use App\Calling\Support\FailureContext;
use App\Calling\Support\PlatformSettings;
use App\Models\ApiToken;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        $this->configureApiDocs();
        PlatformSettings::apply();
        // Long-running workers pick up changes made in the admin page.
        Queue::before(function (JobProcessing $event) {
            FailureContext::working($event->job);
            PlatformSettings::apply();
        });
        Queue::after(fn () => FailureContext::working(null));
        $this->configureDevWorker();
    }

    /** The reference calls the workspace in every path "workspace", where the route binding calls it "current_team". */
    protected function configureApiDocs(): void
    {
        Scramble::configure()->withDocumentTransformers(function (OpenApi $document): void {
            foreach ($document->paths as $path) {
                $path->path = str_replace('{current_team}', '{workspace}', $path->path);
                foreach ($path->operations as $operation) {
                    foreach ($operation->parameters as $parameter) {
                        if ($parameter->name === 'current_team') {
                            $parameter->setName('workspace');
                            $parameter->description = 'The workspace\'s `slug`, from `GET /me`, such as `acme-clinic`.';
                        }
                    }
                }
            }
        });
    }

    /** The API signs in with a bearer token (see App\Models\ApiToken). Each key or device has its own request allowance. */
    protected function configureApiAuth(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by(
            $request->bearerToken() ? 'key:'.sha1($request->bearerToken()) : 'ip:'.$request->ip(),
        ));

        // The phone app before sign-in. Whole towns share one address on mobile networks, so the tight limit is
        // on the sign-in or account being tried and the one on the address only stops floods.
        RateLimiter::for('mobile-open', function (Request $request) {
            $who = collect(['refreshToken', 'challengeId', 'email'])->map(fn (string $field) => $request->input($field))->first(fn (mixed $value) => is_string($value) && $value !== '');

            return array_filter([
                Limit::perMinute(300)->by('mobile-address:'.$request->ip()),
                $who ? Limit::perMinute(20)->by('mobile-who:'.sha1($who)) : null,
            ]);
        });

        Auth::viaRequest('api-token', function (Request $request) {
            $token = ApiToken::findValid($request->bearerToken());
            if (! $token) {
                return null;
            }
            $request->attributes->set('api_token', $token);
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
        // Behind a proxy that ends HTTPS the app would otherwise write http links.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // A list that asks the database once per row fails the tests, never a customer.
        Model::preventLazyLoading(app()->runningUnitTests());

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
