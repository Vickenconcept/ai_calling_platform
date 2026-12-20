<?php

namespace App\Calling\Admin;

use App\Models\AdminChatMessage;
use Laravel\Ai\Messages\Message;

/** The platform admin's conversation about calls, for all workspaces or for one. */
class AdminChat
{
    /** Earlier lines sent along with a new question. */
    private const HISTORY = 10;

    public function __construct(private readonly CallWatch $watch) {}

    public function available(): bool
    {
        return filled(config('ai.providers.openai.key'));
    }

    /** @return list<array{id: int, role: string, content: string, citations: list<int>, workspace: int|null, at: string|null}> */
    public function history(int $userId): array
    {
        return AdminChatMessage::query()->where('user_id', $userId)->whereNull('cleared_at')
            ->latest('id')->limit(30)->get()->reverse()
            ->map(fn (AdminChatMessage $m) => ['id' => $m->id, 'role' => $m->role, 'content' => $m->content, 'citations' => $m->citations ?? [], 'workspace' => $m->team_id, 'at' => $m->created_at?->toIso8601String()])
            ->values()->all();
    }

    public function clear(int $userId): void
    {
        AdminChatMessage::query()->where('user_id', $userId)->whereNull('cleared_at')->update(['cleared_at' => now()]);
    }

    /** The question and its answer are kept together, or neither is. */
    public function ask(int $userId, ?int $teamId, string $scope, string $question): void
    {
        // Lines asked about another workspace are left out, so one workspace's answers never leak into another's.
        $history = array_map(
            fn (array $m) => new Message($m['role'], $m['content']),
            array_slice(array_values(array_filter($this->history($userId), fn (array $m) => $m['workspace'] === $teamId)), -self::HISTORY),
        );
        $lookup = new AdminCallLookup($this->watch, $teamId);

        $answer = (new AdminAssistant($lookup, $scope, $history))->prompt($question)->text;
        [$answer, $citations] = $this->cite($answer, $lookup);

        $who = ['user_id' => $userId, 'team_id' => $teamId];
        AdminChatMessage::query()->create($who + ['role' => 'user', 'content' => $question]);
        AdminChatMessage::query()->create($who + ['role' => 'assistant', 'content' => $answer, 'citations' => $citations]);
    }

    /** @return array{0: string, 1: list<int>} citations of calls the assistant really looked at */
    private function cite(string $answer, AdminCallLookup $lookup): array
    {
        $cited = [];
        $text = (string) preg_replace_callback('/\[calls?\s+([^\]]+)\]/i', function (array $match) use ($lookup, &$cited) {
            preg_match_all('/\d+/', $match[1], $numbers);
            $real = array_values(array_filter(array_map('intval', $numbers[0]), fn (int $id) => $lookup->saw($id)));
            array_push($cited, ...$real);

            return implode('', array_map(fn (int $id) => "[call {$id}]", $real));
        }, $answer);
        $text = (string) preg_replace(['/\*\*|^#+ /m', '/ +([.,;:])/'], ['', '$1'], $text);

        return [trim($text), $cited ? array_values(array_unique($cited)) : array_slice($lookup->seen(), 0, 5)];
    }
}
