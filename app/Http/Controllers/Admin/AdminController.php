<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Trial;
use App\Calling\Enums\ProviderKind;
use App\Calling\Payments\Payments;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(ProviderRegistry $registry, Payments $payments): Response
    {
        $services = [];
        foreach ([ProviderKind::VoiceAgent, ProviderKind::Telephony] as $kind) {
            foreach ($registry->keys($kind) as $key) {
                if ($key === 'fake') {
                    continue;
                }
                $config = $registry->configFor(null, $kind, $key);
                $provider = $kind === ProviderKind::VoiceAgent ? $registry->voiceAgent($key, $config) : $registry->telephony($key, $config);
                $services[] = ['label' => $provider->label(), 'role' => $kind === ProviderKind::VoiceAgent ? 'AI voice' : 'Phone numbers and line', 'ready' => $provider->configured()];
            }
        }

        foreach (array_keys(config('calling.payments.gateways')) as $key) {
            $gateway = $payments->gateway($key);
            $services[] = ['label' => $gateway->label(), 'role' => 'Payments', 'ready' => $gateway->configured()];
        }

        return Inertia::render('admin/Index', [
            'settings' => PlatformSettings::current(),
            'services' => $services,
        ]);
    }

    public function settings(Request $request, Trial $trial): RedirectResponse
    {
        $days = (int) config('calling.trial.days');
        PlatformSettings::save($request->validate([
            'price_cents_per_minute' => ['required', 'integer', 'min:0', 'max:10000'],
            'number_monthly_cents' => ['required', 'integer', 'min:0', 'max:100000'],
            'number_markup_percent' => ['required', 'integer', 'min:0', 'max:1000'],
            'calls_paused' => ['required', 'boolean'],
            'ngn_per_usd' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'trial_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'trial_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'analysis_monthly_limit' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'chat_monthly_limit' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
        ]));
        // Trials already running follow the new length too.
        $trial->shiftRunning((int) config('calling.trial.days') - $days);

        return back()->with('success', 'Settings saved.');
    }

    /** Gives a workspace more free days, or ends its trial (days 0). */
    public function trial(Request $request, Team $team, Trial $trial): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:0', 'max:365']])['days'];
        $days ? $trial->extend($team, $days) : $trial->end($team);

        return back()->with('success', $days ? "{$team->name} has {$days} more free days." : "Free trial ended for {$team->name}.");
    }

    public function credit(Request $request, Team $team, Credits $credits): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $credits->grant($team->id, (int) round($data['amount'] * 100), ($data['note'] ?? null) ?: "Added by {$request->user()->email}");

        return back()->with('success', "Credit added to {$team->name}.");
    }
}
