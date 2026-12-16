<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Numbers\CarrierList;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Support\CustomerMessage;
use App\Calling\Support\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** The numbers everyone calls from, and whether a workspace may get a private one. */
class NumberController extends Controller
{
    public function index(Request $request, CarrierList $carriers, NumberRouting $routing): Response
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
            'numbers' => PhoneNumber::withoutGlobalScopes()->whereIn('team_id', $this->adminTeamIds())->latest('id')
                ->get(['id', 'e164', 'country', 'status', 'shared', 'last_error']),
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
        $data = $request->validate(['shared' => ['required', 'boolean']]);
        $number = $this->platformNumber($number);
        $number->update(['shared' => $data['shared']]);

        return back()->with('success', $data['shared'] ? "Everyone can now call from {$number->e164}." : "{$number->e164} is no longer shared.");
    }

    public function ownNumbers(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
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
