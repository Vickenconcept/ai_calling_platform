<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Support\BackgroundWork;
use App\Calling\Support\FailureAdvice;
use App\Http\Controllers\Controller;
use App\Models\SystemFailure;
use App\Models\SystemFailureHit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FailureController extends Controller
{
    public function index(): Response
    {
        $open = SystemFailure::query()->whereNull('resolved_at')->latest('last_seen_at')->limit(200)
            ->with(['hits' => fn ($q) => $q->latest('id')->limit(10), 'hits.team:id,name,deleted_at', 'hits.user:id,name,email'])->get();

        return Inertia::render('admin/Errors', [
            'failures' => $open->map(fn (SystemFailure $f) => [
                ...$f->only(['id', 'part', 'message', 'location', 'times']),
                'last_seen' => $f->last_seen_at->diffForHumans(),
                'advice' => FailureAdvice::for($f->message),
                'hits' => $f->hits->map(fn (SystemFailureHit $hit) => [
                    'id' => $hit->id, 'action' => $hit->action, 'subject' => $hit->subject,
                    'workspace' => $hit->team?->name, 'person' => $hit->user?->name, 'email' => $hit->user?->email, 'user_id' => $hit->user_id,
                    'message' => $hit->message, 'when' => $hit->created_at?->diffForHumans(),
                ]),
            ]),
            // Calls, billing and reports all wait on the background work, so the admin is told when it stops.
            'background' => BackgroundWork::status(),
        ]);
    }

    /** Marked fixed; it comes back by itself if it happens again. */
    public function resolve(SystemFailure $failure): RedirectResponse
    {
        $failure->update(['resolved_at' => now()]);

        return back()->with('success', 'Marked as fixed.');
    }
}
