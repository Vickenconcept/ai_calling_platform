<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CallResource;
use App\Models\Call;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CallController extends Controller
{
    public function live(): AnonymousResourceCollection
    {
        return CallResource::collection(Call::query()->active()->with(['contact:id,name', 'campaign:id,name', 'agent:id,name'])->latest()->limit(50)->get());
    }

    public function index(): AnonymousResourceCollection
    {
        return CallResource::collection(Call::query()->whereNotIn('status', ['queued', 'dialing', 'in_progress'])
            ->with(['contact:id,name', 'campaign:id,name'])->latest()->paginate(25));
    }

    public function show(Call $call): CallResource
    {
        return (new CallResource($call->load(['contact:id,name', 'campaign:id,name', 'agent:id,name'])))
            ->additional(['transcript' => $call->transcript, 'recording_url' => $call->recording_url]);
    }
}
