<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemFailure;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FailureController extends Controller
{
    public function index(): Response
    {
        $open = SystemFailure::query()->whereNull('resolved_at')->latest('last_seen_at')->limit(200)->get();
        $teams = Team::query()->whereKey($open->pluck('team_id')->filter()->unique()->all())->pluck('name', 'id');

        return Inertia::render('admin/Errors', [
            'failures' => $open->map(fn (SystemFailure $f) => [
                ...$f->only(['id', 'part', 'message', 'location', 'times']),
                'workspace' => $teams[$f->team_id] ?? null,
                'last_seen' => $f->last_seen_at->diffForHumans(),
            ]),
        ]);
    }

    /** Marked fixed; it comes back by itself if it happens again. */
    public function resolve(SystemFailure $failure): RedirectResponse
    {
        $failure->update(['resolved_at' => now()]);

        return back()->with('success', 'Marked as fixed.');
    }
}
