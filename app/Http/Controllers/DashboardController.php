<?php

namespace App\Http\Controllers;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Trial;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Support\DashboardSummary;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Credits $credits, DashboardSummary $summary): Response
    {
        $email = strtolower($request->user()->email);
        $team = $request->attributes->get('team');

        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => ['name' => $invitation->team->name, 'slug' => $invitation->team->slug],
            ]);

        return Inertia::render('Dashboard', [
            'pendingInvitations' => $pendingInvitations,
            ...$summary->forCurrentWorkspace(),
            'balanceCents' => $credits->balanceCents($team->id),
            'trial' => app(Trial::class)->status($team->id),
            'onSharedLine' => (bool) app(CallingNumbers::class)->available($team->id)->first()?->shared,
        ]);
    }
}
