<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Lets an administrator see the app as a customer does, and come back. */
class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();

        if ($user->is($admin) || $user->isPlatformAdmin() || $user->suspended_at || ! $user->hasVerifiedEmail()) {
            return back()->with('error', 'You can only sign in as a verified, active customer.');
        }
        $team = $user->currentTeam ?? $user->personalTeam();
        if (! $team) {
            return back()->with('error', 'This user has no workspace to open.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('impersonator_id', $admin->id);
        Log::info('Impersonation started', ['admin' => $admin->id, 'user' => $user->id]);

        return redirect()->route('dashboard', ['current_team' => $team->slug]);
    }

    public function stop(Request $request): RedirectResponse
    {
        $admin = User::query()->find($request->session()->pull('impersonator_id'));
        abort_unless((bool) $admin?->isPlatformAdmin(), 403);

        Log::info('Impersonation ended', ['admin' => $admin->id, 'user' => $request->user()->id]);
        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route('admin.users.index');
    }
}
