<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\Call;
use Inertia\Inertia;
use Inertia\Response;

class CallController extends Controller
{
    public function live(): Response
    {
        return Inertia::render('calling/LiveCalls', [
            'calls' => Call::query()->active()->with(['contact:id,name', 'campaign:id,name', 'agent:id,name'])->latest()->limit(50)
                ->get(['id', 'campaign_id', 'contact_id', 'agent_id', 'to_number', 'from_number', 'status', 'is_test', 'direction', 'started_at', 'created_at']),
        ]);
    }

    public function index(): Response
    {
        return Inertia::render('calling/CallHistory', [
            'calls' => Call::query()->whereNotIn('status', ['queued', 'dialing', 'in_progress'])->with(['contact:id,name', 'campaign:id,name'])->latest()
                ->paginate(25, ['id', 'campaign_id', 'contact_id', 'to_number', 'status', 'outcome', 'duration_seconds', 'summary', 'is_test', 'direction', 'created_at']),
        ]);
    }

    public function show(Call $call): Response
    {
        return Inertia::render('calling/CallDetail', [
            'call' => $call->load(['contact:id,name,company', 'campaign:id,name', 'agent:id,name', 'insights:id,call_id,kind,topic,detail,quote,severity']),
        ]);
    }
}
