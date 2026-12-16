<?php

namespace App\Http\Controllers\Api;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Calls\AgentRemover;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Support\CustomerMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calling\SaveAgentRequest;
use App\Http\Resources\AgentResource;
use App\Models\Agent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class AgentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return AgentResource::collection(Agent::query()->latest()->paginate(50));
    }

    public function show(Agent $agent): AgentResource
    {
        return new AgentResource($agent);
    }

    /** Saving puts the agent live, as on the web. A failed publish still saves; "live" says which happened. */
    public function store(SaveAgentRequest $request, AgentPublisher $publisher): JsonResponse
    {
        $agent = Agent::create($request->validated())->refresh();
        $published = $this->tryPublish($agent, $publisher);

        return (new AgentResource($agent->refresh()))->additional($published)->response()->setStatusCode(201);
    }

    public function update(SaveAgentRequest $request, Agent $agent, AgentPublisher $publisher): AgentResource
    {
        $agent->update($request->validated());
        $published = $agent->status === 'published' ? $this->tryPublish($agent, $publisher) : [];

        return (new AgentResource($agent->refresh()))->additional($published);
    }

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

    public function destroy(Request $request, Agent $agent, AgentRemover $remover): JsonResponse
    {
        try {
            $remover->remove($agent);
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
