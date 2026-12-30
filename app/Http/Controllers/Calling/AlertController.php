<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What is behind the bell: the same lines the phone app shows, for the person signed in. */
class AlertController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => AppNotification::query()->where('user_id', $request->user()->id)->latest('id')->limit(20)
            ->get(['id', 'type', 'title', 'body', 'call_id', 'campaign_id', 'read_at', 'created_at'])]);
    }

    /** One of them, or all of them when none is named. */
    public function read(Request $request): RedirectResponse
    {
        $id = $request->validate(['id' => ['nullable', 'integer']])['id'] ?? null;
        AppNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')
            ->when($id, fn ($q) => $q->whereKey($id))->update(['read_at' => now()]);

        return back();
    }
}
