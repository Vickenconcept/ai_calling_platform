<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Campaign;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CallController extends Controller
{
    public function live(): Response
    {
        return Inertia::render('calling/LiveCalls', [
            'calls' => Call::query()->active()->with(['contact:id,name', 'campaign:id,name', 'agent:id,name'])->latest()->limit(50)
                ->get(['id', 'campaign_id', 'contact_id', 'agent_id', 'to_number', 'status', 'is_test', 'direction', 'started_at', 'created_at']),
        ]);
    }

    public function index(Request $request): Response
    {
        $campaign = $request->integer('campaign') ? Campaign::query()->find($request->integer('campaign'), ['id', 'name']) : null;
        $show = in_array($request->query('show'), ['callbacks', 'missed', 'incoming'], true) ? $request->query('show') : null;
        $finished = fn () => Call::query()->where('is_test', false)->whereNotIn('status', ['queued', 'dialing', 'in_progress']);

        return Inertia::render('calling/CallHistory', [
            'campaign' => $campaign,
            'show' => $show,
            'counts' => [
                'incoming' => $finished()->where('direction', 'inbound')->count(),
                'callbacks' => $finished()->where('direction', 'inbound')->whereNotNull('callback_of_call_id')->count(),
                'missed' => $finished()->where('direction', 'inbound')->where('outcome', 'no_answer')->count(),
            ],
            'calls' => Call::query()->whereNotIn('status', ['queued', 'dialing', 'in_progress'])->with(['contact:id,name', 'campaign:id,name'])
                ->when($campaign, fn ($q) => $q->where('campaign_id', $campaign->id))
                ->when($show, fn ($q) => $q->where('direction', 'inbound')->when($show === 'callbacks', fn ($w) => $w->whereNotNull('callback_of_call_id'))->when($show === 'missed', fn ($w) => $w->where('outcome', 'no_answer')))
                ->latest()
                ->paginate(25, ['id', 'campaign_id', 'contact_id', 'to_number', 'status', 'outcome', 'duration_seconds', 'summary', 'is_test', 'direction', 'callback_of_call_id', 'created_at'])->withQueryString(),
        ]);
    }

    public function show(Call $call): Response
    {
        return Inertia::render('calling/CallDetail', [
            'call' => $call->load(['contact:id,name,company', 'campaign:id,name', 'agent:id,name,use_case', 'insights:id,call_id,kind,topic,detail,quote,severity'])->makeHidden('from_number'),
        ]);
    }
}
