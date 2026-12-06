<?php

namespace App\Http\Controllers;

use App\Calling\Billing\Credits;
use App\Models\Agent;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\PhoneNumber;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Credits $credits): Response
    {
        $email = strtolower($request->user()->email);
        $team = $request->attributes->get('team');
        $week = now()->subDays(7);
        $calls = Call::query()->countsAsCall()->where('created_at', '>=', $week);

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
            'stats' => [
                'calls_7d' => (clone $calls)->count(),
                'answered_7d' => (clone $calls)->whereNotIn('outcome', ['no_answer', 'voicemail', 'failed'])->whereNotNull('outcome')->count(),
                'interested_7d' => (clone $calls)->whereIn('outcome', ['interested', 'appointment_booked', 'callback_requested'])->count(),
                'opt_outs_7d' => (clone $calls)->where('outcome', 'opted_out')->count(),
                'live' => Call::query()->active()->count(),
            ],
            'setup' => [
                'agents' => Agent::query()->where('status', 'published')->count(),
                'numbers' => PhoneNumber::query()->where('status', 'active')->count(),
                'contacts' => Contact::query()->count(),
                'campaigns_running' => Campaign::query()->where('status', 'running')->count(),
                'test_number_ready' => (bool) CallingSetting::forTeam($team->id)->test_number_confirmed_at,
            ],
            'balanceCents' => $credits->balanceCents($team->id),
        ]);
    }
}
