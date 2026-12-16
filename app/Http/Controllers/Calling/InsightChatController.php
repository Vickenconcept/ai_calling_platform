<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Insights\InsightChat;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class InsightChatController extends Controller
{
    public function store(Request $request, InsightChat $chat): RedirectResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500'], 'tests' => ['sometimes', 'boolean']]);
        $teamId = $request->attributes->get('team')->id;

        if (! $chat->available($teamId)) {
            throw ValidationException::withMessages(['question' => $chat->left($teamId) === 0
                ? 'You have used this month\'s questions.'
                : 'The assistant is switched off. Check Settings.']);
        }

        try {
            $chat->ask($teamId, $request->user()->id, $data['question'], $request->boolean('tests'));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['question' => 'No answer just now. Try again in a minute.']);
        }

        return back();
    }

    public function destroy(Request $request, InsightChat $chat): RedirectResponse
    {
        $chat->clear($request->attributes->get('team')->id, $request->user()->id);

        return back();
    }
}
