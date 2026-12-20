<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PlatformSettings;
use App\Calling\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Jobs\MoveAgentsToVoiceJob;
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

        // The sandbox is for trying the app without keys, so it is only listed while it is the default.
        $listed = fn (ProviderKind $kind) => array_values(array_filter($registry->keys($kind), fn (string $key) => $key !== 'fake'
            || config($kind === ProviderKind::VoiceAgent ? 'calling.default_voice_provider' : 'calling.default_telephony_provider') === 'fake'));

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
        }, $listed($kind));

        return Inertia::render('admin/Services', [
            'workspace' => $team->id,
            'workspaces' => Team::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'voiceProviders' => $describe(ProviderKind::VoiceAgent),
            'telephonyProviders' => $describe(ProviderKind::Telephony),
            'mainCarrier' => config('calling.numbers.main_carrier'),
            'mainVoice' => config('calling.default_voice_provider'),
            'numberCarriers' => $this->numberCarriers($registry),
            'webhookBase' => rtrim((string) config('calling.webhook_base_url'), '/') ?: null,
        ]);
    }

    /**
     * What the numbers part shows: carriers that can be the main one, and the fixed rules around them.
     *
     * @return array{choices: list<array<string, mixed>>, rules: list<array<string, mixed>>}
     */
    private function numberCarriers(ProviderRegistry $registry): array
    {
        $names = fn (array $codes) => array_map(fn (string $code) => (string) config("countries.{$code}.name", $code), $codes);
        $byCountry = (array) config('calling.numbers.routing.countries', []);
        $lockedTo = array_unique(array_merge(...array_values($byCountry) ?: [[]]));
        $fallback = (array) config('calling.numbers.routing.default', []);

        $choices = [];
        foreach ($registry->keys(ProviderKind::Telephony) as $key) {
            $carrier = $registry->telephony($key);
            // A carrier that only serves its own country is a rule, and one that sells no numbers is added by hand: neither is a choice.
            if ($key === 'fake' || in_array($key, $lockedTo, true) || ! $carrier->capabilities()['purchase']) {
                continue;
            }
            $countries = $carrier->capabilities()['countries'];
            $choices[] = [
                'key' => $key, 'label' => $carrier->label(), 'ready' => $carrier->configured(),
                'covers' => $countries ? implode(', ', $names($countries)) : null,
                'backup' => in_array($key, $fallback, true),
            ];
        }

        $rules = [];
        foreach ($byCountry as $code => $keys) {
            $all = array_map(fn (string $key) => $registry->telephony($key), $keys);
            $rules[] = ['country' => $names([$code])[0], 'label' => implode(' and ', array_map(fn ($c) => $c->label(), $all)), 'ready' => (bool) array_filter($all, fn ($c) => $c->configured())];
        }

        return ['choices' => $choices, 'rules' => $rules];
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

    /** Which AI voice talks on calls, for every workspace. Published agents move over in the background. */
    public function voice(Request $request, ProviderRegistry $registry): RedirectResponse
    {
        $key = $request->validate(['voice' => ['required', Rule::in(array_diff($registry->keys(ProviderKind::VoiceAgent), ['fake']))]])['voice'];
        $voice = $registry->voiceAgent($key);
        if (! $voice->configured()) {
            return back()->withErrors(['voice' => "Add {$voice->label()}'s keys to the server settings first."]);
        }
        PlatformSettings::save(['main_voice' => $key]);
        MoveAgentsToVoiceJob::dispatch($key);

        return back()->with('success', "Calls now use {$voice->label()}. Agents are being moved over.");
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
