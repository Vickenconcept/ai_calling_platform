<?php

namespace App\Calling\Insights;

use App\Models\InsightMessage;
use Laravel\Ai\Messages\Message;

/** A person's conversation about their workspace's calls, within the month's allowance. */
class InsightChat
{
    /** Earlier lines sent along with a new question. */
    private const HISTORY = 10;

    public function __construct(private readonly CallAnalysis $analysis) {}

    public function left(int $teamId): int
    {
        $asked = InsightMessage::withoutGlobalScopes()->where('team_id', $teamId)->where('role', 'user')
            ->where('created_at', '>=', now()->startOfMonth())->count();

        return max(0, (int) config('calling.analysis.chat_monthly_limit') - $asked);
    }

    public function available(int $teamId): bool
    {
        return $this->analysis->switchedOn($teamId) && $this->left($teamId) > 0;
    }

    /** @return list<array{id: int, role: string, content: string, citations: list<int>}> */
    public function history(int $teamId, int $userId): array
    {
        return InsightMessage::query()->where('team_id', $teamId)->where('user_id', $userId)->whereNull('cleared_at')
            ->latest('id')->limit(30)->get()->reverse()
            ->map(fn (InsightMessage $m) => ['id' => $m->id, 'role' => $m->role, 'content' => $m->content, 'citations' => $m->citations ?? []])
            ->values()->all();
    }

    public function clear(int $teamId, int $userId): void
    {
        InsightMessage::query()->where('team_id', $teamId)->where('user_id', $userId)->whereNull('cleared_at')
            ->update(['cleared_at' => now()]);
    }

    /** The question and its answer are kept together, or neither is. */
    public function ask(int $teamId, int $userId, string $question, bool $withTests): void
    {
        $history = array_map(
            fn (array $m) => new Message($m['role'], $m['content']),
            array_slice($this->history($teamId, $userId), -self::HISTORY),
        );
        $lookup = new CallLookup($teamId, $withTests);
        [$business, $lineOfWork] = $this->analysis->about($teamId);

        $answer = (new InsightAssistant($business, $lineOfWork, $lookup, $history))->prompt($question)->text;
        [$answer, $citations] = $this->cite($answer, $lookup);

        $who = ['team_id' => $teamId, 'user_id' => $userId];
        InsightMessage::query()->create($who + ['role' => 'user', 'content' => $question]);
        InsightMessage::query()->create($who + ['role' => 'assistant', 'content' => $answer, 'citations' => $citations]);
    }

    /**
     * Keeps citations of calls the assistant really looked at and drops any other.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function cite(string $answer, CallLookup $lookup): array
    {
        $cited = [];
        $text = (string) preg_replace_callback('/\[calls?\s+([^\]]+)\]/i', function (array $match) use ($lookup, &$cited) {
            preg_match_all('/\d+/', $match[1], $numbers);
            $real = array_values(array_filter(array_map('intval', $numbers[0]), fn (int $id) => $lookup->saw($id)));
            array_push($cited, ...$real);

            return implode('', array_map(fn (int $id) => "[call {$id}]", $real));
        }, $answer);

        // The panel shows plain text, so bold and heading marks would be read out as symbols.
        $text = (string) preg_replace(['/\*\*|^#+ /m', '/ +([.,;:])/'], ['', '$1'], $text);

        // An answer without a citation still shows which calls were opened for it.
        return [trim($text), $cited ? array_values(array_unique($cited)) : array_slice($lookup->seen(), 0, 5)];
    }
}
