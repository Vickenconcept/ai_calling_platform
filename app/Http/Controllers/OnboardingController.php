<?php

namespace App\Http\Controllers;

use App\Calling\Agents\AgentLibrary;
use App\Calling\Agents\JobIdeas;
use App\Calling\Billing\Trial;
use App\Calling\Calls\AgentPublisher;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Support\PhoneRegions;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Models\Agent;
use App\Models\CallingSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The setup wizard: a few questions, then a first agent that already speaks the language of the work. */
class OnboardingController extends Controller
{
    public function show(Request $request, AgentLibrary $library, VoiceProfileCatalog $catalog, CallingNumbers $numbers, Trial $trial, JobIdeas $ideas): Response|RedirectResponse
    {
        $team = $request->attributes->get('team');
        if (! $team->needs_setup) {
            return to_route('dashboard', ['current_team' => $team->slug]);
        }

        return Inertia::render('onboarding/Index', [
            'industries' => $library->industries(),
            'library' => collect(config('industries'))->map(fn ($field, string $key) => $library->templates($key))->all(),
            'voices' => array_values(array_map(fn ($p) => ['id' => $p->id, 'region' => $p->region], $catalog->all())),
            'sharedNumber' => $numbers->shared($team->id)->first()?->e164,
            'trial' => $trial->status($team->id),
            // Only asked for once someone has typed a line of work that is not listed.
            'designed' => Inertia::optional(function () use ($request, $library, $ideas, $team) {
                $occupation = Str::limit($request->string('occupation')->trim()->value(), 120, '');
                $jobs = $ideas->for($team->id, $occupation);

                return $jobs ? ['goals' => array_keys($jobs), 'templates' => $library->templates(AgentLibrary::OTHER, $occupation, $jobs)] : null;
            }),
        ]);
    }

    public function store(Request $request, AgentLibrary $library, AgentPublisher $publisher, JobIdeas $ideas): RedirectResponse
    {
        $team = $request->attributes->get('team');
        abort_unless($team->needs_setup, 403);

        $data = $request->validate([
            'industry' => ['required', Rule::in([...array_keys(config('industries')), AgentLibrary::OTHER])],
            'occupation' => ['nullable', 'required_if:industry,'.AgentLibrary::OTHER, 'string', 'max:120'],
            'business_name' => ['required', 'string', 'max:191'],
            'role' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', Rule::in(array_keys(config('countries')))],
            'goal' => ['required', Rule::in(array_keys(config('agent_templates')))],
            'agent_name' => ['required', 'string', 'max:191'],
            'voice_profile_id' => ['nullable', 'string', 'max:60'],
            'test_number' => ['nullable', 'string', 'max:32'],
            'confirm_test_number' => ['required_with:test_number', 'boolean'],
        ]);

        $phone = null;
        if (filled($data['test_number'] ?? null) && $request->boolean('confirm_test_number')) {
            $phone = PhoneRegions::normalize($data['test_number'], $data['country'])
                ?? throw ValidationException::withMessages(['test_number' => 'Enter your phone number with + and the country code.']);
        }

        $jobs = $data['industry'] === AgentLibrary::OTHER ? $ideas->cached($data['occupation']) : [];
        $template = $library->templates($data['industry'], $data['occupation'] ?? null, $jobs)[$data['goal']];

        $agent = DB::transaction(function () use ($team, $data, $template, $phone, $jobs) {
            $settings = CallingSetting::forTeam($team->id);
            $settings->forceFill(['country' => $data['country']] + ($phone ? ['test_number' => $phone, 'test_number_confirmed_at' => now()] : []))->save();

            $team->forceFill([
                'needs_setup' => false,
                'setup_profile' => array_intersect_key($data, array_flip(['industry', 'occupation', 'business_name', 'role', 'country', 'goal'])) + ($jobs ? ['jobs' => $jobs] : []),
            ])->save();

            return Agent::create([
                'name' => $data['agent_name'],
                'business_name' => $data['business_name'],
                'use_case' => $template['use_case'],
                'objective' => $template['objective'] ?: null,
                'opening_line' => $template['opening_line'] ?: null,
                'qualification_questions' => $template['questions'],
                'knowledge' => $template['facts'],
                'restrictions' => $template['restrictions'],
                'voice_profile_id' => $data['voice_profile_id'] ?? null,
            ]);
        });

        // A voice service that is down must not undo the setup: the agent stays, ready to Go live.
        try {
            $publisher->publish($agent->refresh());
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            return to_route('dashboard', ['current_team' => $team->slug])->with('success', "{$agent->name} is created. Open AI Agents and press Go live.");
        }

        return to_route('dashboard', ['current_team' => $team->slug])->with('success', "{$agent->name} is ready. Test it on your phone.");
    }
}
