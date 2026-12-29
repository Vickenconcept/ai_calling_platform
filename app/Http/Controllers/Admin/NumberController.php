<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\CarrierList;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\CustomerMessage;
use App\Calling\Support\PhoneRegions;
use App\Calling\Support\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The numbers everyone calls from, and whether a workspace may get a private one. */
class NumberController extends Controller
{
    public function index(Request $request, CarrierList $carriers, NumberRouting $routing, CallingNumbers $capacity, ProviderRegistry $registry): Response
    {
        return Inertia::render('admin/Numbers', [
            'sharedOn' => (bool) config('calling.numbers.shared_enabled'),
            'ownForAll' => (bool) config('calling.numbers.own_for_all'),
            'buyingOpen' => (bool) config('calling.numbers.allow_purchase'),
            'waiting' => Team::query()->whereNotNull('own_numbers_requested_at')->count(),
            // Workspaces that can only call while the shared number works.
            'dependents' => Team::query()->whereNotIn('id', PhoneNumber::withoutGlobalScopes()->where('status', 'active')->select('team_id'))->count(),
            'carriers' => $carriers->for($request->user()->currentTeam->id, true),
            'routing' => $routing->map(),
            // Carriers whose numbers are asked for by hand, then added here.
            'manualCarriers' => collect($registry->keys(ProviderKind::Telephony))->reject(fn (string $key) => $key === 'fake')
                ->map(fn (string $key) => $registry->telephony($key))->reject(fn ($c) => $c->capabilities()['purchase'])
                ->map(fn ($c) => ['key' => $c->key(), 'label' => $c->label(), 'ready' => $c->configured()])->values(),
            'workspaces' => Team::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'numbers' => PhoneNumber::withoutGlobalScopes()->whereIn('team_id', $this->adminTeamIds())->latest('id')
                ->get(['id', 'e164', 'country', 'status', 'shared', 'last_error', 'telephony_provider', 'max_concurrent'])
                ->map(fn (PhoneNumber $n) => [...$n->only(['id', 'e164', 'country', 'status', 'shared', 'last_error']), 'carrier' => $registry->has(ProviderKind::Telephony, $n->telephony_provider) ? $registry->telephony($n->telephony_provider)->label() : $n->telephony_provider, 'capacity' => $capacity->capacity($n), 'in_use' => $capacity->inUse($n), 'custom_capacity' => $n->max_concurrent !== null]),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        PlatformSettings::save($request->validate([
            'shared_numbers' => ['sometimes', 'boolean'],
            'own_numbers_for_all' => ['sometimes', 'boolean'],
            'allow_number_purchase' => ['sometimes', 'boolean'],
        ]));

        return back()->with('success', 'Saved.');
    }

    /**
     * A number the admin already holds at a carrier that sells no numbers by API (Africa's Talking).
     * It goes to everyone as a shared number, or to one workspace alone.
     */
    public function register(Request $request, ProviderRegistry $registry, NumberProvisioner $numbers): RedirectResponse
    {
        $manual = array_values(array_filter($registry->keys(ProviderKind::Telephony), fn (string $key) => $key !== 'fake' && ! $registry->telephony($key)->capabilities()['purchase']));
        $data = $request->validate([
            'telephony_provider' => ['required', Rule::in($manual)],
            'e164' => ['required', 'string', 'max:32'],
            'workspace' => ['nullable', 'integer', 'exists:teams,id'],
            'shared' => ['sometimes', 'boolean'],
            'max_concurrent' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $e164 = PhoneRegions::normalize($data['e164'], 'NG');
        if ($e164 === null) {
            return back()->withErrors(['e164' => 'That does not look like a phone number. Start with + and the country code.']);
        }
        $carrier = $registry->telephony($data['telephony_provider']);
        if (! $carrier->configured()) {
            return back()->withErrors(['telephony_provider' => "Add {$carrier->label()}'s SIP details to the server settings first."]);
        }

        if (PhoneNumber::withoutGlobalScopes()->where('e164', $e164)->exists()) {
            return back()->withErrors(['e164' => 'That number is already added.']);
        }

        $workspace = $data['workspace'] ?? null;
        $number = PhoneNumber::withoutGlobalScopes()->create([
            'team_id' => $workspace ?? $this->adminTeamIds()->first(),
            'e164' => $e164, 'country' => PhoneRegions::country($e164), 'telephony_provider' => $data['telephony_provider'],
            'provider_number_id' => $e164, 'source' => 'byo', 'status' => 'connecting', 'monthly_cost_cents' => 0,
            'shared' => $workspace === null && $request->boolean('shared', true), 'max_concurrent' => $data['max_concurrent'] ?? null,
        ]);
        $numbers->queueConnect($number);
        if ($workspace) {
            // The number they asked for is on its way, so the request is answered.
            Team::query()->whereKey($workspace)->update(['own_numbers_requested_at' => null, 'own_number_request' => null]);
        }

        return back()->with('success', "{$e164} is being connected.");
    }

    public function connect(int $number, NumberProvisioner $numbers): RedirectResponse
    {
        $number = $this->platformNumber($number);
        if ($number->status !== 'active') {
            $number->update(['status' => $number->provider_number_id ? 'connecting' : 'ordering', 'last_error' => null]);
            $numbers->queueConnect($number);
        }

        return back();
    }

    public function destroy(int $number, NumberProvisioner $numbers): RedirectResponse
    {
        $number = $this->platformNumber($number);

        try {
            $numbers->remove($number);
        } catch (NumberSetupException $e) {
            return back()->with('error', $e->getMessage());
        } catch (ProviderException|UnsupportedOperation $e) {
            report($e);

            return back()->with('error', CustomerMessage::for(request()->user(), $e));
        }

        return back()->with('success', 'Number removed.');
    }

    private function platformNumber(int $id): PhoneNumber
    {
        return PhoneNumber::withoutGlobalScopes()->whereIn('team_id', $this->adminTeamIds())->findOrFail($id);
    }

    /** Only the platform's own numbers can be shared: a customer's number is theirs. */
    public function share(Request $request, int $number): RedirectResponse
    {
        $data = $request->validate(['shared' => ['sometimes', 'boolean'], 'max_concurrent' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500']]);
        $number = $this->platformNumber($number);
        $number->update($data);

        if (! array_key_exists('shared', $data)) {
            return back()->with('success', 'Saved.');
        }

        return back()->with('success', $data['shared'] ? "Everyone can now call from {$number->e164}." : "{$number->e164} is no longer shared.");
    }

    public function ownNumbers(Request $request, Team $team, NumberRouting $routing): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $asked = $team->own_number_request;

        // Allowing them is not enough where numbers are not sold online: the request stays open until theirs is added.
        if ($data['enabled'] && isset($asked['country']) && ! isset($asked['setup']) && ! $routing->sellsOnline($asked['country'])) {
            $team->forceFill(['own_numbers_enabled' => true, 'own_number_request' => ['setup' => '1'] + $asked])->save();

            return back()->with('success', "Allowed. {$asked['country']} numbers are not sold online, so add one for {$team->name}.");
        }

        $team->forceFill(['own_numbers_enabled' => $data['enabled'], 'own_numbers_requested_at' => null, 'own_number_request' => null])->save();

        return back()->with('success', $data['enabled'] ? "{$team->name} can now get its own number." : "Private numbers are off for {$team->name}.");
    }

    /** @return Collection<int, int> Workspaces a platform administrator belongs to. */
    private function adminTeamIds(): Collection
    {
        $emails = array_filter(array_map('trim', explode(',', strtolower((string) config('app.admin_email')))));

        return User::query()->whereIn('email', $emails)->whereNotNull('email_verified_at')->get()
            ->flatMap(fn (User $user) => $user->teams()->pluck('teams.id'))->unique()->values();
    }
}
