<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\AgentPublisher;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Insights\CallAnalysis;
use App\Calling\Insights\InsightChat;
use App\Calling\Insights\InsightReport;
use App\Calling\Insights\IssueAdvice;
use App\Calling\Mobile\Figures;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\CallInsight;
use App\Models\CallIssue;
use App\Models\WeeklyReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class InsightController extends Controller
{
    public function index(Request $request, InsightReport $report, CallAnalysis $analysis, InsightChat $chat, Figures $figures): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $withTests = $request->boolean('tests');

        return Inertia::render('calling/CommandCenter', [
            'report' => $report->build($teamId, $withTests),
            'withTests' => $withTests,
            'reading' => $analysis->switchedOn($teamId),
            'agentResults' => $figures->period($teamId, 'week')['agents'],
            'agents' => Agent::query()->orderByDesc('status')->latest('id')->get(['id', 'name']),
            'weeklyReports' => WeeklyReport::query()->latest('week_start')->limit(8)->get(['id', 'week_start', 'data']),
            'chat' => [
                'messages' => $chat->history($teamId, $request->user()->id),
                'available' => $chat->available($teamId),
                'left' => $chat->left($teamId),
                // Asked in the words of the workspace's own line of work.
                'person' => config('industries.'.($request->attributes->get('team')->setup_profile['industry'] ?? 'general').'.person', 'customer'),
            ],
        ]);
    }

    public function mark(Request $request): RedirectResponse
    {
        $data = $request->validate($this->point() + ['status' => ['required', Rule::in(CallIssue::STATUSES)]]);

        $this->issue($data)->fill([
            'status' => $data['status'],
            'marked_at' => $data['status'] === 'open' ? null : now(),
        ])->save();

        return back();
    }

    public function advise(Request $request, CallAnalysis $analysis, IssueAdvice $advice): RedirectResponse
    {
        $data = $request->validate($this->point());
        $teamId = $request->attributes->get('team')->id;
        if (! $analysis->switchedOn($teamId)) {
            return back()->with('error', 'Call reading is switched off, so there are no suggestions.');
        }

        try {
            $issue = $advice->for($teamId, $data['kind'], $data['topic']);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'No suggestions just now. Try again in a minute.');
        }
        abort_if($issue === null, 404);

        return back();
    }

    /** The owner's answer to something callers asked goes into what the agent knows. */
    public function teach(Request $request, AgentPublisher $publisher): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['unanswered', 'request'])],
            'topic' => ['required', 'string', 'max:80'],
            'agent_id' => ['required', 'integer'],
            'answer' => ['required', 'string', 'max:400'],
        ]);
        $issue = $this->issue($data);
        $agent = Agent::query()->findOrFail($data['agent_id']);

        $knowledge = (array) $agent->knowledge;
        if (count($knowledge) >= 60) {
            throw ValidationException::withMessages(['answer' => "{$agent->name} already knows 60 things. Edit the agent to make room."]);
        }
        $agent->update(['knowledge' => [...$knowledge, "About {$data['topic']}: {$data['answer']}"]]);
        $issue->fill(['status' => 'fixed', 'marked_at' => now()])->save();

        if ($agent->status === 'published') {
            try {
                $publisher->publish($agent);
            } catch (ProviderNotConfigured|ProviderException $e) {
                report($e);

                return back()->with('error', "Saved, but {$agent->name} could not be updated live. Press Republish on the agent.");
            }
        }

        return back()->with('success', "{$agent->name} knows this now.");
    }

    /** @return array<string, array<int, mixed>> */
    private function point(): array
    {
        return [
            'kind' => ['required', Rule::in(array_values(array_diff(CallInsight::KINDS, ['praise'])))],
            'topic' => ['required', 'string', 'max:80'],
        ];
    }

    /** @param  array{kind: string, topic: string}  $data */
    private function issue(array $data): CallIssue
    {
        // Only a point the workspace's own callers raised can be marked.
        abort_unless(CallInsight::query()->where('kind', $data['kind'])->where('topic', $data['topic'])->exists(), 404);

        return CallIssue::query()->firstOrNew(['kind' => $data['kind'], 'topic' => $data['topic']]);
    }
}
