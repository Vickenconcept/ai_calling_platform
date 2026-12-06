<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Billing\Credits;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\UsageEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request, Credits $credits): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $monthStart = now()->startOfMonth();
        $minutes = UsageEntry::query()->where('type', 'call_minutes')->where('created_at', '>=', $monthStart);

        return Inertia::render('calling/Billing', [
            'balanceCents' => $credits->balanceCents($teamId),
            'pricePerMinuteCents' => (int) config('calling.billing.price_cents_per_minute'),
            'month' => [
                'calls' => Call::query()->countsAsCall()->where('created_at', '>=', $monthStart)->count(),
                'minutes' => (float) (clone $minutes)->sum('quantity'),
                'spentCents' => -1 * (int) (clone $minutes)->sum('amount_cents'),
            ],
            'entries' => UsageEntry::query()->latest()->limit(30)->get(['id', 'type', 'quantity', 'amount_cents', 'description', 'created_at']),
        ]);
    }
}
