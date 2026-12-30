<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Agents\AgentLibrary;
use App\Calling\Billing\Plans;
use App\Calling\Calls\AgentPublisher;
use App\Calling\Calls\AgentRemover;
use App\Calling\Calls\TestCallService;
use App\Calling\Exceptions\AgentInUseException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\TestCallRefused;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\CustomerMessage;
use App\Calling\Support\PhoneRegions;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Calling\Voice\VoiceProfileResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\SaveAgentRequest;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\Contact;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AgentController extends Controller
{
    public function index(Request $request, VoiceProfileCatalog $catalog, VoiceProfileResolver $resolver, ProviderRegistry $registry): Response
    {
        try {
            $provider = $registry->voiceAgentFor($request->attributes->get('team')->id)->key();
        } catch (ProviderNotConfigured) {
            // The page still opens without a key; publishing is what explains what is missing.
            $provider = (string) config('calling.default_voice_provider');
        }

        // The voices on offer are what the service the platform uses can speak, so switching it changes the list.
        $usable = $registry->usableVoiceServices();
        $main = (string) config('calling.default_voice_provider');
        $services = in_array($main, $usable, true) ? [$main] : $usable;
        $library = app(AgentLibrary::class);
        $profile = $request->attributes->get('team')->setup_profile ?? [];

        return Inertia::render('calling/Agents', [
            'testNumber' => CallingSetting::forTeam($request->attributes->get('team')->id)->test_number,
            'numbers' => app(CallingNumbers::class)->choices($request->attributes->get('team')->id, $request->user()->isPlatformAdmin()),
            'contacts' => Contact::query()->latest('id')->limit(100)->get(['id', 'name']),
            'agents' => Agent::query()->latest()->get(['id', 'name', 'business_name', 'use_case', 'voice_profile_id', 'status', 'version', 'voice_provider', 'opening_line', 'objective', 'knowledge', 'qualification_questions', 'restrictions', 'transfer_number', 'personality', 'speaking_speed']),
            'industries' => $library->industries(),
            'library' => collect(config('industries'))->map(fn ($field, string $key) => $library->templates($key))->all()
                + [AgentLibrary::OTHER => $library->templates(AgentLibrary::OTHER, $profile['occupation'] ?? null, $profile['jobs'] ?? [])],
            'profile' => ['industry' => $profile['industry'] ?? 'general', 'goal' => $profile['goal'] ?? null, 'business_name' => $profile['business_name'] ?? '', 'occupation' => $profile['occupation'] ?? null],
            'countryLanguages' => array_map(fn (array $c) => $c['languages'], config('countries')),
            'voiceProfiles' => array_map(fn ($p) => ['id' => $p->id, 'label' => $p->label, 'region' => $p->region, 'language' => $p->language, 'languages' => $p->languages, 'support' => $resolver->bestSupport($p->id, $services)], $catalog->all()),
        ]);
    }

    /** Saving puts the agent live: there is no separate step to remember. */
    public function store(SaveAgentRequest $request, AgentPublisher $publisher)
    {
        if ($refusal = app(Plans::class)->agentRefusal($request->attributes->get('team')->id)) {
            throw ValidationException::withMessages(['name' => $refusal]);
        }
        $agent = Agent::create($request->validated());

        try {
            $warnings = $publisher->publish($agent->refresh());
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            return back()->with('error', 'Saved, but it is not live yet. Press Go live to try again.');
        }

        return back()->with('success', 'Your agent is live.'.($warnings ? ' '.implode(' ', $warnings) : ''));
    }

    /** A published agent is pushed to the voice provider again, so what you see is what it says. */
    public function update(SaveAgentRequest $request, Agent $agent, AgentPublisher $publisher)
    {
        $agent->update($request->validated());

        if ($agent->status !== 'published') {
            return back()->with('success', 'Agent saved.');
        }

        try {
            $warnings = $publisher->publish($agent);
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            return back()->with('error', 'Saved, but the live agent could not be updated. Press Republish to try again.');
        }

        return back()->with('success', 'Agent saved and updated.'.($warnings ? ' '.implode(' ', $warnings) : ''));
    }

    public function publish(Request $request, Agent $agent, AgentPublisher $publisher)
    {
        try {
            $warnings = $publisher->publish($agent);
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            return back()->with('error', CustomerMessage::for($request->user(), $e));
        }

        return back()->with('success', 'Agent published.'.($warnings ? ' '.implode(' ', $warnings) : ''));
    }

    /**
     * Place a test call
     *
     * Rings the workspace's own saved test phone, so the owner hears the agent. There is no way to pass any
     * other destination. To set the phone, send `test_number` with `confirm_test_number: true`, which says the
     * number is theirs; it is saved for next time. A call needs credit and a number to call from, and answers
     * `422` with a plain message when something is missing. Limited to 10 a minute.
     *
     * Send `contact_id` to have the agent speak as if calling that contact. `phone_number_id` is only needed when
     * the workspace owns several numbers.
     *
     * @response array{id: int}
     */
    #[Group('Test calls', description: 'Hear an agent on your own phone before it calls anyone else.', weight: 35)]
    public function testCall(Request $request, Agent $agent, TestCallService $tests)
    {
        $teamId = $request->attributes->get('team')->id;
        if ($request->filled('test_number')) {
            $request->validate(['test_number' => ['string', 'max:32'], 'confirm_test_number' => ['accepted']]);
            $settings = CallingSetting::forTeam($teamId);
            $number = PhoneRegions::normalize($request->string('test_number')->toString(), $settings->country)
                ?? throw ValidationException::withMessages(['test_number' => 'Enter your phone number with + and the country code.']);
            $settings->forceFill(['test_number' => $number, 'test_number_confirmed_at' => now()])->save();
        }

        $choice = $request->validate(['phone_number_id' => ['nullable', 'integer'], 'contact_id' => ['nullable', 'integer']]);

        try {
            $call = $tests->start($teamId, $agent, $choice['phone_number_id'] ?? null, $choice['contact_id'] ?? null);
        } catch (TestCallRefused|ProviderNotConfigured $e) {
            $message = $e instanceof TestCallRefused ? $e->getMessage() : CustomerMessage::for($request->user(), $e);
            if ($request->expectsJson()) {
                throw ValidationException::withMessages(['call' => $message]);
            }

            return back()->with('error', $message);
        }

        return $request->expectsJson()
            ? response()->json(['id' => $call->id])
            : back()->with('success', 'Test call queued. Your phone will ring shortly.');
    }

    public function destroy(Agent $agent, AgentRemover $remover)
    {
        try {
            $remover->remove($agent);
        } catch (AgentInUseException $e) {
            return back()->with('error', $e->getMessage());
        } catch (ProviderException|ProviderNotConfigured $e) {
            report($e);

            return back()->with('error', 'Could not stop this agent answering your number. Try again.');
        }

        return back();
    }
}
