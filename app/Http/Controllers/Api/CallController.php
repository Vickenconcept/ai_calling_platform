<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CallResource;
use App\Models\Call;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Calls', description: 'Every call the agents made or answered, with what was said and how it ended.', weight: 50)]
class CallController extends Controller
{
    /**
     * List calls happening now
     *
     * Up to 50 calls that are ringing or in progress.
     */
    public function live(): AnonymousResourceCollection
    {
        return CallResource::collection(Call::query()->active()->with(['contact:id,name', 'campaign:id,name', 'agent:id,name'])->latest()->limit(50)->get());
    }

    /**
     * List finished calls
     *
     * Newest first, 25 per page. Calls still in progress are in **List calls happening now**.
     */
    public function index(): AnonymousResourceCollection
    {
        return CallResource::collection(Call::query()->whereNotIn('status', ['queued', 'dialing', 'in_progress'])
            ->with(['contact:id,name', 'campaign:id,name'])->latest()->paginate(25));
    }

    /**
     * Get a call
     *
     * Includes the `summary`, the `transcript` and, where the workspace records calls, a `recording_url`. Recording links are private: fetch them with the same token.
     */
    public function show(Call $call): CallResource
    {
        return (new CallResource($call->load(['contact:id,name', 'campaign:id,name', 'agent:id,name'])))
            ->additional(['transcript' => $call->transcript, 'recording_url' => $call->recording_url]);
    }
}
