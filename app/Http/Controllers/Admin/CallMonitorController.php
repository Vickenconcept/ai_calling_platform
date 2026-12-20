<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Admin\AdminChat;
use App\Calling\Admin\CallWatch;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Throwable;

/** Every call on the platform, with what looks wrong and an assistant to ask. Admin only. */
class CallMonitorController extends Controller
{
    private const OUTCOMES = ['interested', 'not_interested', 'callback_requested', 'appointment_booked', 'opted_out', 'wrong_number', 'no_answer', 'voicemail', 'failed', 'none'];

    public function index(Request $request, CallWatch $watch, AdminChat $chat): Response
    {
        $filters = $request->validate([
            'workspace' => ['nullable', 'integer'], 'days' => ['nullable', Rule::in([1, 7, 30])],
            'outcome' => ['nullable', Rule::in(self::OUTCOMES)], 'q' => ['nullable', 'string', 'max:80'],
        ]);
        $teamId = isset($filters['workspace']) ? (int) $filters['workspace'] : null;
        $days = (int) ($filters['days'] ?? 7);

        $teams = Team::query()->orderBy('name')->limit(500)->get(['id', 'name']);
        $names = $teams->pluck('name', 'id');
        $paused = $teamId ? CallingSetting::forTeam($teamId)->kill_switch : false;

        $calls = $watch->calls($teamId, $filters['outcome'] ?? null, $filters['q'] ?? null, $days)
            ->latest('id')->paginate(25, ['id', 'team_id', 'direction', 'from_number', 'to_number', 'status', 'outcome', 'duration_seconds', 'is_test', 'created_at'])
            ->withQueryString()
            ->through(fn (Call $c) => [...$c->only(['id', 'direction', 'from_number', 'to_number', 'status', 'outcome', 'duration_seconds', 'is_test']),
                'workspace' => $names[$c->team_id] ?? 'Deleted workspace', 'created_at' => $c->created_at->toIso8601String()]);

        $selected = $request->integer('call') ? Call::withoutGlobalScopes()->find($request->integer('call')) : null;

        return Inertia::render('admin/Calls', [
            'workspaces' => $teams,
            'filters' => ['workspace' => $teamId, 'days' => $days, 'outcome' => $filters['outcome'] ?? null, 'q' => $filters['q'] ?? null],
            'paused' => $paused,
            'figures' => $watch->figures($teamId, $days),
            'busiest' => $teamId ? [] : $watch->busiest($days),
            'flags' => $watch->flags($teamId),
            'calls' => $calls,
            'selected' => $selected ? [
                ...$selected->only(['id', 'direction', 'from_number', 'to_number', 'status', 'outcome', 'disconnection_reason', 'duration_seconds', 'summary', 'transcript', 'is_test', 'error']),
                'workspace' => $names[$selected->team_id] ?? 'Deleted workspace', 'created_at' => $selected->created_at->toIso8601String(),
            ] : null,
            'chat' => ['messages' => $chat->history($request->user()->id), 'available' => $chat->available()],
        ]);
    }

    /** Stops or allows all calls from one workspace. The same switch the workspace owner has. */
    public function pause(Request $request, Team $team): RedirectResponse
    {
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];
        CallingSetting::forTeam($team->id)->forceFill(['kill_switch' => $paused])->save();

        return back()->with('success', $paused ? "Calls from {$team->name} are paused." : "Calls from {$team->name} are allowed again.");
    }

    public function ask(Request $request, AdminChat $chat, CallWatch $watch): RedirectResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500'], 'workspace' => ['nullable', 'integer', 'exists:teams,id']]);
        if (! $chat->available()) {
            throw ValidationException::withMessages(['question' => 'The assistant is switched off. Add the AI key to the server settings.']);
        }
        $teamId = isset($data['workspace']) ? (int) $data['workspace'] : null;
        $scope = $teamId ? 'only the workspace "'.Team::withTrashed()->whereKey($teamId)->value('name').'"' : 'all workspaces';

        try {
            $chat->ask($request->user()->id, $teamId, $scope, $data['question']);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['question' => $e instanceof ProviderConnectionException
                ? 'Could not reach the AI service. Check the internet connection and send it again.'
                : 'No answer just now. Try again in a minute.']);
        }

        return back();
    }

    public function clear(Request $request, AdminChat $chat): RedirectResponse
    {
        $chat->clear($request->user()->id);

        return back();
    }
}
