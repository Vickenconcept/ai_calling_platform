<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use App\Models\ProviderSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function index(Request $request, ProviderRegistry $registry): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $settings = ProviderSetting::query()->get()->keyBy(fn ($s) => $s->kind.':'.$s->provider);

        $describe = fn (ProviderKind $kind) => array_map(function (string $key) use ($registry, $settings, $kind) {
            $p = $kind === ProviderKind::VoiceAgent ? $registry->voiceAgent($key) : $registry->telephony($key);
            $s = $settings->get($kind->value.':'.$key);

            return [
                'key' => $key, 'label' => $p->label(), 'capabilities' => $p->capabilities(),
                'is_stub' => method_exists($p, 'isStub') && $p->isStub(),
                'mode' => $s?->mode ?? 'managed', 'enabled' => (bool) ($s?->enabled ?? true), 'is_default' => (bool) ($s?->is_default ?? false),
                // Credentials are never sent back to the browser, only whether some are saved.
                'has_credentials' => ! empty($s?->credentials),
                'platform_configured' => $p->configured(),
            ];
        }, $registry->keys($kind));

        return Inertia::render('calling/Integrations', [
            'voiceProviders' => $describe(ProviderKind::VoiceAgent),
            'telephonyProviders' => $describe(ProviderKind::Telephony),
            'settings' => CallingSetting::forTeam($teamId)->only(['kill_switch', 'recording_enabled', 'test_number', 'test_number_confirmed_at', 'mode']),
            'webhookBase' => rtrim((string) config('calling.webhook_base_url'), '/') ?: null,
        ]);
    }

    public function update(Request $request, string $kind, string $provider, ProviderRegistry $registry)
    {
        $kindEnum = ProviderKind::tryFrom($kind);
        abort_unless($kindEnum && $registry->has($kindEnum, $provider), 404);

        $d = $request->validate([
            'mode' => ['required', 'in:managed,byo'],
            'enabled' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'credentials' => ['nullable', 'array'], 'credentials.*' => ['nullable', 'string', 'max:500'],
            'options' => ['nullable', 'array'], 'options.*' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = ProviderSetting::query()->firstOrNew(['kind' => $kind, 'provider' => $provider]);
        $setting->fill(['mode' => $d['mode'], 'enabled' => $d['enabled'], 'is_default' => $d['is_default'], 'options' => array_filter($d['options'] ?? [])]);
        // Blank credential fields keep the saved value, so re-saving the form never wipes a key.
        $setting->credentials = array_merge((array) $setting->credentials, array_filter($d['credentials'] ?? [], fn ($v) => filled($v)));
        $setting->save();

        if ($d['is_default']) {
            ProviderSetting::query()->where('kind', $kind)->where('provider', '!=', $provider)->update(['is_default' => false]);
        }

        return back()->with('success', 'Integration saved.');
    }
}
