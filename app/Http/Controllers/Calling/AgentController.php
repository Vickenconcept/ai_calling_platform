<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Calls\TestCallService;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\TestCallRefused;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Calling\Voice\VoiceProfileResolver;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentController extends Controller
{
    public function index(Request $request, VoiceProfileCatalog $catalog, VoiceProfileResolver $resolver, ProviderRegistry $registry): Response
    {
        $provider = $registry->voiceAgentFor($request->attributes->get('team')->id)->key();

        return Inertia::render('calling/Agents', [
            'agents' => Agent::query()->latest()->get(['id', 'name', 'business_name', 'use_case', 'voice_profile_id', 'status', 'version', 'voice_provider', 'opening_line', 'objective']),
            'countryLanguages' => array_map(fn (array $c) => $c['languages'], config('countries')),
            'voiceProfiles' => array_map(fn ($p) => ['id' => $p->id, 'label' => $p->label, 'region' => $p->region, 'language' => $p->language, 'languages' => $p->languages, 'support' => $resolver->resolve($p->id, $provider)->support], $catalog->all()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'business_name' => ['required', 'string', 'max:191'],
            'use_case' => ['required', 'string', 'max:60'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'voice_profile_id' => ['nullable', 'string', 'max:60'],
            'opening_line' => ['nullable', 'string', 'max:500'],
            'transfer_number' => ['nullable', 'string', 'max:32'],
        ]);

        Agent::create($data);

        return back()->with('success', 'Agent saved. Publish it to make it callable.');
    }

    public function publish(Agent $agent, AgentPublisher $publisher)
    {
        try {
            $warnings = $publisher->publish($agent);
        } catch (ProviderNotConfigured|ProviderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Agent published.'.($warnings ? ' '.implode(' ', $warnings) : ''));
    }

    /** Calls the owner's own saved number. There is no way to pass a destination. */
    public function testCall(Request $request, Agent $agent, TestCallService $tests)
    {
        try {
            $tests->start($request->attributes->get('team')->id, $agent);
        } catch (TestCallRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Test call queued. Your phone will ring shortly.');
    }

    public function destroy(Agent $agent)
    {
        $agent->delete();

        return back();
    }
}
