<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PlatformSettings;
use App\Calling\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\ProviderSetting;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The voice and phone services behind a workspace. Customers never see any of this. */
class ServiceController extends Controller
{
    public function index(Request $request, ProviderRegistry $registry, TenantContext $tenant): Response
    {
        $team = Team::query()->find($request->integer('workspace')) ?? $request->user()->currentTeam ?? Team::query()->firstOrFail();
        $settings = $tenant->run($team->id, fn () => ProviderSetting::query()->get()->keyBy(fn ($s) => $s->kind.':'.$s->provider));

        $describe = fn (ProviderKind $kind) => array_map(function (string $key) use ($registry, $settings, $kind) {
            $p = $kind === ProviderKind::VoiceAgent ? $registry->voiceAgent($key) : $registry->telephony($key);
            $s = $settings->get($kind->value.':'.$key);

            return [
                'key' => $key, 'label' => $p->label(), 'capabilities' => $p->capabilities(),
                'mode' => $s?->mode ?? 'managed', 'enabled' => (bool) ($s?->enabled ?? true), 'is_default' => (bool) ($s?->is_default ?? false),
                // Credentials are never sent back to the browser, only whether some are saved.
                'has_credentials' => ! empty($s?->credentials),
                'platform_configured' => $p->configured(),
            ];
        }, $registry->keys($kind));

        return Inertia::render('admin/Services', [
            'workspace' => $team->id,
            'workspaces' => Team::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'voiceProviders' => $describe(ProviderKind::VoiceAgent),
            'telephonyProviders' => $describe(ProviderKind::Telephony),
            'mainCarrier' => config('calling.numbers.main_carrier'),
            'webhookBase' => rtrim((string) config('calling.webhook_base_url'), '/') ?: null,
        ]);
    }

    /** Which carrier new numbers come from, for every workspace. Numbers already bought stay where they are. */
    public function carrier(Request $request, ProviderRegistry $registry): RedirectResponse
    {
        $key = $request->validate(['carrier' => ['required', Rule::in(array_diff($registry->keys(ProviderKind::Telephony), ['fake']))]])['carrier'];
        $carrier = $registry->telephony($key);
        if (! $carrier->configured()) {
            return back()->withErrors(['carrier' => "Add {$carrier->label()}'s keys to the server settings first."]);
        }
        PlatformSettings::save(['main_carrier' => $key]);

        return back()->with('success', "New numbers now come from {$carrier->label()}.");
    }

    public function update(Request $request, Team $team, string $kind, string $provider, ProviderRegistry $registry, TenantContext $tenant): RedirectResponse
    {
        $kindEnum = ProviderKind::tryFrom($kind);
        abort_unless($kindEnum && $registry->has($kindEnum, $provider), 404);

        $d = $request->validate([
            'mode' => ['required', 'in:managed,byo'],
            'enabled' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'credentials' => ['nullable', 'array'], 'credentials.*' => ['nullable', 'string', 'max:500'],
        ]);

        $tenant->run($team->id, function () use ($d, $kind, $provider) {
            $setting = ProviderSetting::query()->firstOrNew(['kind' => $kind, 'provider' => $provider]);
            $setting->fill(['mode' => $d['mode'], 'enabled' => $d['enabled'], 'is_default' => $d['is_default']]);
            // Blank credential fields keep the saved value, so re-saving the form never wipes a key.
            $setting->credentials = array_merge((array) $setting->credentials, array_filter($d['credentials'] ?? [], fn ($v) => filled($v)));
            $setting->save();

            if ($d['is_default']) {
                ProviderSetting::query()->where('kind', $kind)->where('provider', '!=', $provider)->update(['is_default' => false]);
            }
        });

        return back()->with('success', 'Service saved.');
    }
}
