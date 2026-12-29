<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Enums\ProviderKind;
use App\Calling\Providers\ElevenLabs\ElevenLabsVoiceAgentProvider;
use App\Calling\Providers\Retell\RetellVoiceAgentProvider;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\FailureLog;
use App\Calling\Support\PlatformSettings;
use App\Calling\Tenancy\TenantContext;
use App\Calling\Voice\CustomVoice;
use App\Calling\Voice\RetellVoiceImporter;
use App\Http\Controllers\Controller;
use App\Jobs\MoveAgentsToVoiceJob;
use App\Models\PhoneNumber;
use App\Models\ProviderSetting;
use App\Models\Team;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** The voice and phone services behind a workspace. Customers never see any of this. */
class ServiceController extends Controller
{
    public function index(Request $request, ProviderRegistry $registry, TenantContext $tenant, RetellVoiceImporter $importer): Response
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
            'connections' => $this->connections($registry),
            'importedVoices' => $this->importedVoices(),
            'missingStarterVoices' => $importer->missing(),
            'libraryReady' => $registry->has(ProviderKind::VoiceAgent, 'elevenlabs') && $registry->voiceAgent('elevenlabs')->configured(),
            'retellReady' => $registry->has(ProviderKind::VoiceAgent, 'retell') && $registry->voiceAgent('retell')->configured(),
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

    /**
     * Every number with the carrier it was bought from and the voice service that answers it.
     *
     * @return list<array<string, mixed>>
     */
    private function connections(ProviderRegistry $registry): array
    {
        $label = function (ProviderKind $kind, ?string $key) use ($registry): string {
            if (! $key || ! $registry->has($kind, $key)) {
                return $key ?: 'Not set';
            }

            return $kind === ProviderKind::VoiceAgent ? $registry->voiceAgent($key)->label() : $registry->telephony($key)->label();
        };

        return PhoneNumber::withoutGlobalScopes()->orderBy('id')->limit(50)->get()->map(fn (PhoneNumber $n) => [
            'id' => $n->id, 'e164' => $n->e164, 'country' => $n->country, 'shared' => (bool) $n->shared, 'status' => $n->status,
            'carrier' => $label(ProviderKind::Telephony, $n->telephony_provider),
            'voice' => $this->answeredBy($registry, $n, $label),
        ])->all();
    }

    /** A voice service that takes numbers has to have been given this one, so say when it has not. */
    private function answeredBy(ProviderRegistry $registry, PhoneNumber $number, Closure $label): string
    {
        $main = (string) config('calling.default_voice_provider');

        // One that takes none can only call from numbers of its own company.
        if (! $number->voice_provider && $registry->has(ProviderKind::VoiceAgent, $main)
            && ($registry->voiceAgent($main)->capabilities()['sip_import'] || $number->telephony_provider !== $main)) {
            return 'Not connected';
        }

        return $label(ProviderKind::VoiceAgent, $number->voice_provider ?: $main);
    }

    /**
     * Every voice added on Retell: the Nigerian starters and the ones picked from the library.
     *
     * @return list<array{id: string, name: string, note: string}>
     */
    private function importedVoices(): array
    {
        $labels = collect((array) config('voice_profiles.profiles', []))->pluck('label', 'id');
        $byVoice = [];

        foreach (PlatformSettings::importedRetellVoices() as $profile => $voiceId) {
            $byVoice[$voiceId][] = (string) ($labels[$profile] ?? $profile);
        }

        $voices = array_map(fn (string $id, array $profiles) => ['id' => $id, 'name' => implode(', ', $profiles), 'note' => 'Nigerian starter voice'], array_keys($byVoice), array_values($byVoice));
        foreach (PlatformSettings::customVoices() as $v) {
            $voices[] = ['id' => $v['id'], 'name' => $v['name'], 'note' => ucfirst($v['gender']).' · '.($v['region'] === 'INT' ? 'any country' : (string) config("countries.{$v['region']}.name", $v['region']))];
        }

        return $voices;
    }

    /** Looks through ElevenLabs's public library for voices to bring into Retell. */
    public function searchVoices(Request $request, ProviderRegistry $registry): JsonResponse
    {
        $d = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'gender' => ['nullable', 'in:male,female']]);
        $eleven = $registry->has(ProviderKind::VoiceAgent, 'elevenlabs') ? $registry->voiceAgent('elevenlabs') : null;

        if (! $eleven instanceof ElevenLabsVoiceAgentProvider || ! $eleven->configured()) {
            return response()->json(['voices' => [], 'message' => 'Add the ElevenLabs keys to the server settings to search its voices.']);
        }

        try {
            return response()->json(['voices' => $eleven->searchLibraryVoices((string) ($d['q'] ?? ''), $d['gender'] ?? null)]);
        } catch (Throwable $e) {
            FailureLog::record($e, 'Voice search');

            return response()->json(['voices' => [], 'message' => 'The voice library could not be reached just now. See the Errors page.']);
        }
    }

    /** Brings one library voice into Retell, where it joins the agent voice list under its own name. */
    public function addVoice(Request $request, ProviderRegistry $registry): RedirectResponse
    {
        $d = $request->validate([
            'voice_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'owner' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'gender' => ['nullable', 'string', 'max:20'],
            'accent' => ['nullable', 'string', 'max:80'],
        ]);
        $retell = $registry->has(ProviderKind::VoiceAgent, 'retell') ? $registry->voiceAgent('retell') : null;

        if (! $retell instanceof RetellVoiceAgentProvider || ! $retell->configured()) {
            return back()->withErrors(['voices' => 'Add Retell\'s keys to the server settings first.']);
        }

        try {
            $retellId = $retell->importCommunityVoice('elevenlabs', $d['voice_id'], 'Calling · '.$d['name'], $d['owner']);
        } catch (Throwable $e) {
            FailureLog::record($e, 'Voice import');

            return back()->withErrors(['voices' => 'That voice could not be added to Retell. See the Errors page.']);
        }

        PlatformSettings::addCustomVoice(CustomVoice::fromLibrary(['gender' => (string) ($d['gender'] ?? ''), 'accent' => (string) ($d['accent'] ?? '')] + $d, $retellId));

        return back()->with('success', 'Added. It is now in the voice list when you build an agent.');
    }

    public function removeVoice(string $voice): RedirectResponse
    {
        PlatformSettings::forgetImportedRetellVoice($voice);
        PlatformSettings::forgetCustomVoice($voice);

        return back()->with('success', 'That voice is removed. Agents that used it speak with the standard voice until they are changed.');
    }

    public function importVoices(RetellVoiceImporter $importer): RedirectResponse
    {
        $result = $importer->run();

        if (! $result['ready']) {
            return back()->withErrors(['voices' => 'Add Retell\'s keys to the server settings first.']);
        }
        if ($result['failed']) {
            return back()->withErrors(['voices' => 'Some voices could not be brought in: '.implode(', ', array_keys($result['failed'])).'. See the Errors page.']);
        }

        return back()->with('success', 'The Nigerian voices are now on Retell. Agents use them the next time they are saved.');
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
