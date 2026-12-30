<?php

namespace App\Http\Middleware;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Billing\Trial;
use App\Calling\Numbers\OwnNumberAccess;
use App\Models\AppNotification;
use App\Models\CallingSetting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'isAdmin' => (bool) $user?->isPlatformAdmin(),
                'ownNumbers' => fn () => $user?->currentTeam ? OwnNumberAccess::relevant($user->currentTeam, $user) : false,
            ],
            // What is left to call with, shown at the top of every page.
            'credit' => fn () => $user?->currentTeam ? $this->credit($user->currentTeam->id) : null,
            // Unread lines behind the bell. The lines themselves are read when it is opened.
            'alerts' => fn () => $user?->currentTeam ? AppNotification::withoutGlobalScopes()->where('team_id', $user->currentTeam->id)->where('user_id', $user->id)->whereNull('read_at')->count() : 0,
            'impersonating' => fn () => $request->hasSession() && $request->session()->has('impersonator_id'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'number_search' => $request->session()->get('number_search'),
                'import_errors' => $request->session()->get('import_errors'),
                'api_key' => $request->session()->get('api_key'),
            ],
            // Home country is only a default for what is shown first; every country stays selectable.
            'region' => fn () => $user?->currentTeam ? [
                'country' => CallingSetting::withoutGlobalScopes()->where('team_id', $user->currentTeam->id)->value('country'),
                'countries' => collect(config('countries'))->map(fn (array $c, string $code) => ['code' => $code, 'name' => $c['name'], 'dial' => $c['dial'], 'tz' => $c['tz']])->sortBy('name')->values(),
            ] : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
        ];
    }

    /** @return array{cents: int, minutes: int, trial_days: int|null, trial_ended: bool, trial_used: string|null, needs_plan: bool, state: string} */
    private function credit(int $teamId): array
    {
        $credits = app(Credits::class);
        $cents = $credits->balanceCents($teamId);
        $price = max(1, app(Plans::class)->pricePerMinute($teamId));
        $trial = app(Trial::class)->status($teamId);
        $onTrial = (bool) ($trial['active'] ?? false);

        return [
            'cents' => $cents,
            'minutes' => max(0, intdiv($cents, $price)),
            'trial_days' => $onTrial ? $trial['days_left'] : null,
            // Only worth saying while there is no credit to carry on with.
            'trial_ended' => $trial !== null && ! $onTrial && $cents <= 0 && ! $credits->isPlatformTeam($teamId),
            'trial_used' => $onTrial && $trial['minutes_limit'] ? "{$trial['minutes_used']} of {$trial['minutes_limit']} free minutes used" : null,
            // With nothing left, whether the way on is a plan or more credit.
            'needs_plan' => $cents <= 0 && ! $onTrial && app(Plans::class)->needsPlan($teamId),
            'state' => match (true) {
                $credits->isPlatformTeam($teamId) => 'platform',
                $onTrial => 'trial',
                $cents <= 0 => 'empty',
                $cents < $price * 20 => 'low',
                default => 'good',
            },
        ];
    }
}
