<?php

namespace App\Calling\Insights;

use App\Models\CallInsight;
use App\Models\CallIssue;

/** Asks what can be done about a recurring point and keeps the answer with it. */
class IssueAdvice
{
    public function __construct(private readonly CallAnalysis $analysis) {}

    /** Null when nobody raised the point in this workspace. */
    public function for(int $teamId, string $kind, string $topic): ?CallIssue
    {
        $rows = CallInsight::query()->where('team_id', $teamId)->where('kind', $kind)->where('topic', $topic);
        $notes = (clone $rows)->latest('occurred_at')->limit(15)->pluck('detail');
        if ($notes->isEmpty()) {
            return null;
        }

        $answer = (new IssueAdvisor(...$this->analysis->about($teamId)))
            ->prompt("{$kind} about {$topic}:\n- ".$notes->implode("\n- "));

        $issue = CallIssue::query()->firstOrNew(['team_id' => $teamId, 'kind' => $kind, 'topic' => $topic]);
        $issue->fill([
            'advice' => collect($answer['actions'] ?? [])->filter()->take(3)->values()->all(),
            'advised_count' => $rows->count(),
        ])->save();

        return $issue;
    }
}
