<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\CallTimeline;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Support\CsvExport;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $filters = $this->filters($request);
        $finished = fn () => Call::query()->where('is_test', false)->whereNotIn('status', CallStatus::active());

        return Inertia::render('calling/CallHistory', [
            'campaign' => $filters['campaign'] ? Campaign::query()->find($filters['campaign'], ['id', 'name']) : null,
            'filters' => $filters,
            'results' => [...array_map(fn (CallOutcome $o) => ['value' => $o->value, 'label' => $o->label()], CallOutcome::cases()), ['value' => 'none', 'label' => 'No result']],
            'counts' => [
                'waiting' => Call::query()->waitingForPerson()->count(),
                'incoming' => $finished()->where('direction', 'inbound')->count(),
                'callbacks' => $finished()->where('direction', 'inbound')->whereNotNull('callback_of_call_id')->count(),
                'missed' => $finished()->where('direction', 'inbound')->where('outcome', 'no_answer')->count(),
            ],
            'calls' => $this->matching($filters)->with(['contact:id,name', 'campaign:id,name'])
                ->when($filters['show'] === 'waiting', fn ($q) => $q->orderByDesc('urgent'))->latest()
                ->paginate(25, ['id', 'campaign_id', 'contact_id', 'to_number', 'status', 'outcome', 'duration_seconds', 'summary', 'is_test', 'direction', 'callback_of_call_id', 'urgent', 'handled_at', 'created_at'])->withQueryString(),
        ]);
    }

    /** Every call the page's filters match, as a file. */
    public function export(Request $request, CsvExport $csv): StreamedResponse
    {
        $team = $request->attributes->get('team');
        $zone = $csv->timezone($request, $team->id);
        $filters = $this->filters($request);
        $name = ($filters['campaign'] ? Campaign::query()->find($filters['campaign'], ['id', 'name'])?->name.' ' : '').'calls';

        return $csv->download($team->id, $name, ['Name', 'Phone', 'Direction', 'Campaign', 'Agent', "When ({$zone})", 'Result', 'Seconds', 'Try', 'Interest', 'Summary', 'Test call'],
            $this->matching($filters)->with(['contact:id,name', 'campaign:id,name', 'agent:id,name']), fn (Call $call) => [
                $call->contact?->name,
                $call->to_number,
                $call->direction === 'inbound' ? 'Incoming' : 'Outgoing',
                $call->campaign?->name,
                $call->agent?->name,
                $call->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i'),
                CallOutcome::tryFrom((string) $call->outcome)?->label() ?? ucfirst($call->status),
                $call->duration_seconds,
                $call->attempt_number,
                $call->interest_score,
                $call->summary,
                $call->is_test ? 'Yes' : 'No',
            ]);
    }

    /** @return array{campaign: int|null, show: string|null, result: string|null, days: int|null, q: string|null} anything unknown is ignored */
    private function filters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';

        return [
            'campaign' => (int) $text('campaign') ?: null,
            'show' => in_array($text('show'), ['waiting', 'callbacks', 'missed', 'incoming'], true) ? $text('show') : null,
            'result' => $text('result') === 'none' || CallOutcome::tryFrom($text('result')) ? $text('result') : null,
            'days' => in_array((int) $text('days'), [1, 7, 30, 90], true) ? (int) $text('days') : null,
            'q' => mb_substr($text('q'), 0, 80) ?: null,
        ];
    }

    /**
     * @param  array{campaign: int|null, show: string|null, result: string|null, days: int|null, q: string|null}  $filters
     * @return Builder<Call>
     */
    private function matching(array $filters): Builder
    {
        ['campaign' => $campaign, 'show' => $show, 'result' => $result, 'days' => $days, 'q' => $search] = $filters;

        return Call::query()->whereNotIn('status', CallStatus::active())
            ->when($campaign, fn ($q) => $q->where('campaign_id', $campaign))
            ->when($show === 'waiting', fn ($q) => $q->waitingForPerson())
            ->when($show && $show !== 'waiting', fn ($q) => $q->where('direction', 'inbound')->when($show === 'callbacks', fn ($w) => $w->whereNotNull('callback_of_call_id'))->when($show === 'missed', fn ($w) => $w->where('outcome', 'no_answer')))
            ->when($result, fn ($q) => $result === 'none' ? $q->whereNull('outcome') : $q->where('outcome', $result))
            ->when($days, fn ($q) => $q->where('created_at', '>=', now()->subDays($days)))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('to_number', 'like', "%{$search}%")->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%"))));
    }

    public function show(Request $request, Call $call): Response
    {
        return Inertia::render('calling/CallDetail', [
            'call' => $call->load(['contact:id,name,company', 'campaign:id,name', 'agent:id,name,use_case', 'insights:id,call_id,kind,topic,detail,quote,severity'])->makeHidden('from_number'),
            'timeline' => CallTimeline::for($call, $request->user()->isPlatformAdmin()),
            'waiting' => Call::query()->whereKey($call->id)->waitingForPerson()->exists(),
            'handled' => $call->handled_at ? ['at' => $call->handled_at->toIso8601String(), 'by' => $call->handler()->value('name')] : null,
        ]);
    }

    /** Someone on the team has dealt with what the caller needed, or puts it back for the team. */
    public function handled(Request $request, Call $call): RedirectResponse
    {
        $handled = (bool) $request->validate(['handled' => ['required', 'boolean']])['handled'];
        $call->forceFill($handled
            ? ['handled_at' => $call->handled_at ?? now(), 'handled_by' => $call->handled_by ?? $request->user()->id]
            : ['handled_at' => null, 'handled_by' => null])->save();

        return back()->with('success', $handled ? 'Marked as handled for your whole team.' : 'Back on the list of people waiting.');
    }
}
