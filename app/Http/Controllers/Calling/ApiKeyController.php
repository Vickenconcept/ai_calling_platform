<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Support\ApiReference;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Developers page: API keys for this workspace, and what they can be used for. */
class ApiKeyController extends Controller
{
    private const LIMIT = 10;

    public function index(Request $request): Response
    {
        $team = $request->attributes->get('team');

        return Inertia::render('calling/Developers', [
            'keys' => ApiToken::query()->keys()->where('team_id', $team->id)->latest('id')
                ->get(['id', 'name', 'hint', 'read_only', 'last_used_at', 'created_at']),
            'baseUrl' => url('/api/v1'),
            'workspace' => $team->slug,
            'canManage' => $this->canManage($request),
            'reference' => ApiReference::groups(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $team = $request->attributes->get('team');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'read_only' => ['boolean']]);

        if (ApiToken::query()->keys()->where('team_id', $team->id)->count() >= self::LIMIT) {
            return back()->withErrors(['name' => 'You can have up to '.self::LIMIT.' keys. Remove one you no longer use first.']);
        }

        // Shown once, on the page that comes back: only the hash is kept.
        return back()->with('api_key', ApiToken::issueKey($request->user(), $team, $data['name'], (bool) ($data['read_only'] ?? false)));
    }

    public function destroy(Request $request, int $key): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);

        ApiToken::query()->keys()->where('team_id', $request->attributes->get('team')->id)->whereKey($key)->firstOrFail()->delete();

        return back();
    }

    /** Owners and admins make keys: a key can act for the whole workspace. */
    private function canManage(Request $request): bool
    {
        return in_array($request->user()->teamRole($request->attributes->get('team'))?->value, ['owner', 'admin'], true);
    }
}
