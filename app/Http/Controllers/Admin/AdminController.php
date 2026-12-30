<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Trial;
use App\Calling\Campaigns\CampaignLimits;
use App\Calling\Enums\ProviderKind;
use App\Calling\Payments\Payments;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Jobs\RenewNumberRentalsJob;
use App\Models\CallingSetting;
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
            'ceilings' => ['max_concurrent' => app(CampaignLimits::class)->hardCeiling('max_concurrent'), 'calls_per_minute' => app(CampaignLimits::class)->hardCeiling('calls_per_minute')],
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
            'test_calls_per_hour' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'analysis_monthly_limit' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'chat_monthly_limit' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            ...$this->limitRules(),
        ]));
        // Trials already running follow the new length too.
        $trial->shiftRunning((int) config('calling.trial.days') - $days);
        // Campaigns that are not finished follow the new limits too.
        app(CampaignLimits::class)->applyToAllCampaigns();

        return back()->with('success', 'Settings saved.');
    }

    /** Gives one account its own campaign limits. A blank box returns that limit to the platform value. */
    public function limits(Request $request, Team $team, CampaignLimits $limits): RedirectResponse
    {
        $data = $request->validate(array_map(fn (array $rules) => ['nullable', ...array_slice($rules, 1)], $this->accountLimitRules()));
        CallingSetting::forTeam($team->id)->forceFill(array_merge(array_fill_keys(CampaignLimits::FIELDS, null), array_filter($data, fn ($v) => $v !== null)))->save();
        $limits->applyToCampaigns($team->id);

        return back()->with('success', "Limits saved for {$team->name}.");
    }

    /** @return array<string, list<string>> */
    private function limitRules(): array
    {
        $rules = [];
        foreach ($this->accountLimitRules() as $field => $rule) {
            $rules["campaign_{$field}"] = ['sometimes', ...$rule];
        }

        return $rules;
    }

    /** @return array<string, list<string>> */
    private function accountLimitRules(): array
    {
        $limits = app(CampaignLimits::class);

        return [
            'max_concurrent' => ['required', 'integer', 'min:1', 'max:'.$limits->hardCeiling('max_concurrent')],
            'calls_per_minute' => ['required', 'integer', 'min:1', 'max:'.$limits->hardCeiling('calls_per_minute')],
            'daily_call_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'retry_interval_minutes' => ['required', 'integer', 'min:5', 'max:10080'],
        ];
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
            'amount' => ['required', 'numeric', 'between:-100000,100000', 'not_in:0'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $cents = (int) round($data['amount'] * 100);
        if ($cents < 0) {
            $credits->remove($team->id, $cents, ($data['note'] ?? null) ?: 'Correction');

            return back()->with('success', "Credit taken back from {$team->name}.");
        }
        $credits->grant($team->id, $cents, ($data['note'] ?? null) ?: 'Credit added for you');
        rescue(fn () => RenewNumberRentalsJob::dispatch());

        return back()->with('success', "Credit added to {$team->name}.");
    }
}
