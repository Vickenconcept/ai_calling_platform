<?php

namespace App\Http\Controllers\Api;

use App\Calling\Billing\Plans;
use App\Calling\Calls\AgentPublisher;
use App\Calling\Calls\AgentRemover;
use App\Calling\Exceptions\AgentInUseException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Support\CustomerMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\SaveAgentRequest;
use App\Http\Resources\AgentResource;
use App\Models\Agent;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

#[Group('Agents', description: 'An agent is the AI caller: who it is, what it says, what it knows and what it must never do.', weight: 30)]
class AgentController extends Controller
{
    /**
     * List agents
     *
     * The workspace's AI agents, newest first, 50 per page.
     */
    public function index(): AnonymousResourceCollection
    {
        return AgentResource::collection(Agent::query()->latest()->paginate(50));
    }

    /**
     * Get an agent
     */
    public function show(Agent $agent): AgentResource
    {
        return new AgentResource($agent);
    }

    /**
     * Create an agent
     *
     * Saving also puts the agent live, the same as on the web. If going live fails (for example a service is down) the agent is still saved: `live` is `false` and `warnings` says what to do, and you can call **Publish an agent** again later. `voice_profile_id` picks the language and accent, from the profiles the dashboard offers for the workspace's country.
     *
     * @response 201 AgentResource
     */
    public function store(SaveAgentRequest $request, AgentPublisher $publisher): JsonResponse
    {
        if ($refusal = app(Plans::class)->agentRefusal($request->attributes->get('team')->id)) {
            throw ValidationException::withMessages(['name' => $refusal]);
        }
        $agent = Agent::create($request->validated())->refresh();
        $published = $this->tryPublish($agent, $publisher);

        return (new AgentResource($agent->refresh()))->additional($published)->response()->setStatusCode(201);
    }

    /**
     * Update an agent
     *
     * A live agent is published again with the change, so what you save is what callers hear. `live` and `warnings` in the answer say how that went.
     */
    public function update(SaveAgentRequest $request, Agent $agent, AgentPublisher $publisher): AgentResource
    {
        $agent->update($request->validated());
        $published = $agent->status === 'published' ? $this->tryPublish($agent, $publisher) : [];

        return (new AgentResource($agent->refresh()))->additional($published);
    }

    /**
     * Publish an agent
     *
     * Puts the agent live, or updates the live copy. Answers `422` with a plain message if it cannot be done right now. `warnings` lists anything worth knowing, such as a language that is only an approximate match.
     */
    public function publish(Request $request, Agent $agent, AgentPublisher $publisher): AgentResource
    {
        try {
            $warnings = $publisher->publish($agent);
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            throw ValidationException::withMessages(['agent' => CustomerMessage::for($request->user(), $e)]);
        }

        return (new AgentResource($agent->refresh()))->additional(['live' => true, 'warnings' => $warnings]);
    }

    /**
     * Delete an agent
     *
     * Removes the agent, and its live copy where there is one.
     */
    public function destroy(Request $request, Agent $agent, AgentRemover $remover): JsonResponse
    {
        try {
            $remover->remove($agent);
        } catch (AgentInUseException $e) {
            throw ValidationException::withMessages(['agent' => $e->getMessage()]);
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            throw ValidationException::withMessages(['agent' => CustomerMessage::for($request->user(), $e)]);
        }

        return response()->json(status: 204);
    }

    /** @return array{live: bool, warnings: list<string>} */
    private function tryPublish(Agent $agent, AgentPublisher $publisher): array
    {
        try {
            return ['live' => true, 'warnings' => $publisher->publish($agent)];
        } catch (ProviderNotConfigured|ProviderException $e) {
            report($e);

            return ['live' => false, 'warnings' => ['Saved, but it is not live yet. Try publishing again.']];
        }
    }
}
