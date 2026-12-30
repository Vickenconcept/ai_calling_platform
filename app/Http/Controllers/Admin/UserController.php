<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Teams\StartNewAccount;
use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Billing\Trial;
use App\Calling\Campaigns\CampaignLimits;
use App\Calling\Numbers\CallingNumbers;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = (string) $request->query('search', '');
        $filter = (string) $request->query('filter', '');

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($filter === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when($filter === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($filter === 'requests', fn ($q) => $q->whereHas('teams', fn ($t) => $t->whereNotNull('own_numbers_requested_at')))
            ->withCount(['teams', 'teams as number_requests' => fn ($q) => $q->whereNotNull('own_numbers_requested_at')])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/Users', [
            'users' => $users->through(fn (User $user) => $this->present($request, $user) + [
                'teams_count' => $user->teams_count, 'asked_for_number' => (int) $user->number_requests > 0,
            ]),
            'counts' => [
                'all' => User::query()->count(),
                'unverified' => User::query()->whereNull('email_verified_at')->count(),
                'suspended' => User::query()->whereNotNull('suspended_at')->count(),
                'requests' => User::query()->whereHas('teams', fn ($t) => $t->whereNotNull('own_numbers_requested_at'))->count(),
            ],
            'totals' => [
                'workspaces' => Team::query()->count(),
                'numbers' => PhoneNumber::withoutGlobalScopes()->count(),
                'calls' => Call::withoutGlobalScopes()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'search' => $search,
            'filter' => $filter,
        ]);
    }

    public function show(Request $request, User $user, Credits $credits): Response
    {
        return Inertia::render('admin/User', [
            'account' => $this->present($request, $user),
            'plans' => app(Plans::class)->onOffer()->map->only(['id', 'name', 'price_cents', 'credit_cents'])->values(),
            'workspaces' => $user->teams()->get()->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'role' => (string) $team->pivot->getRawOriginal('role'),
                'balance_cents' => $credits->balanceCents($team->id),
                'plan' => ($now = app(Plans::class)->current($team->id)) ? [
                    'name' => $now->plan->name, 'price_cents' => $now->price_cents, 'ends_at' => $now->current_period_end->toIso8601String(),
                    'renews' => $now->card !== null && ! $now->cancelled_at, 'past_due' => $now->status === 'past_due',
                ] : null,
                'trial' => app(Trial::class)->status($team->id),
                'limits' => [
                    'own' => Arr::only(CallingSetting::forTeam($team->id)->getAttributes(), CampaignLimits::FIELDS),
                    'platform' => Arr::only(config('calling.defaults'), CampaignLimits::FIELDS),
                    'effective' => app(CampaignLimits::class)->forTeam($team->id),
                ],
                'setup' => $team->setup_profile ? [...$team->setup_profile, 'industry' => config("industries.{$team->setup_profile['industry']}.label")] : null,
                'numbers' => PhoneNumber::withoutGlobalScopes()->where('team_id', $team->id)->pluck('e164'),
                'own_numbers_enabled' => $team->own_numbers_enabled || config('calling.numbers.own_for_all'),
                'own_for_all' => (bool) config('calling.numbers.own_for_all'),
                'requested' => $team->own_numbers_requested_at !== null,
                'request' => $team->own_number_request,
                'shared' => app(CallingNumbers::class)->shared($team->id)->pluck('e164'),
                'agents' => Agent::withoutGlobalScopes()->where('team_id', $team->id)->count(),
                'calls' => Call::withoutGlobalScopes()->where('team_id', $team->id)->count(),
            ])->values(),
        ]);
    }

    public function store(Request $request, StartNewAccount $startAccount): RedirectResponse
    {
        $data = $this->validateUser($request);

        $user = DB::transaction(function () use ($data, $startAccount) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->forceFill(['email_verified_at' => $data['verified'] ? now() : null])->save();
            $startAccount->handle($user);

            return $user;
        });

        return to_route('admin.users.show', $user)->with('success', 'User created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->assertMayChange($request, $user);
        $data = $this->validateUser($request, $user);

        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'email_verified_at' => $data['verified'] ? ($user->email_verified_at ?? now()) : null,
        ]);
        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
            $user->setRememberToken(null);
        }
        $user->save();

        return back()->with('success', 'User updated.');
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        $this->assertNotProtected($request, $user);
        $suspend = $request->boolean('suspended');
        $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();

        return back()->with('success', $suspend ? 'User suspended.' : 'User reactivated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->assertNotProtected($request, $user);
        $alone = $user->teams()->get()->filter(fn (Team $team) => $team->members()->count() === 1);

        // A number bought through us keeps costing money until it is given back.
        if (PhoneNumber::withoutGlobalScopes()->whereIn('team_id', $alone->pluck('id'))->where('source', '!=', 'byo')->exists()) {
            return back()->with('error', 'This user still has numbers bought here. Remove them first (sign in as the user), then delete.');
        }

        DB::transaction(function () use ($user, $alone) {
            $alone->each(fn (Team $team) => $team->delete());
            $user->delete();
        });

        return to_route('admin.users.index')->with('success', 'User deleted.');
    }

    /** @return array<string, mixed> */
    private function validateUser(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::default()],
            'verified' => ['required', 'boolean'],
        ]);
    }

    /** Another administrator's sign-in details are theirs alone. */
    private function assertMayChange(Request $request, User $user): void
    {
        abort_if($user->isPlatformAdmin() && ! $user->is($request->user()), 403, 'You cannot change another administrator.');
    }

    private function assertNotProtected(Request $request, User $user): void
    {
        abort_if($user->is($request->user()) || $user->isPlatformAdmin(), 403, 'Administrator accounts cannot be suspended or deleted.');
    }

    /** @return array<string, mixed> */
    private function present(Request $request, User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'verified' => $user->email_verified_at !== null,
            'suspended' => $user->suspended_at !== null,
            'admin' => $user->isPlatformAdmin(),
            'self' => $user->is($request->user()),
            'joined' => $user->created_at?->toDateString(),
        ];
    }
}
