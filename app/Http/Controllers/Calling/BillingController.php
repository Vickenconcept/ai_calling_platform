<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Billing\Credits;
use App\Calling\Payments\Payments;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\UsageEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request, Credits $credits, Payments $payments): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $monthStart = now()->startOfMonth();
        $minutes = UsageEntry::query()->where('type', 'call_minutes')->where('created_at', '>=', $monthStart);

        return Inertia::render('calling/Billing', [
            'balanceCents' => $credits->balanceCents($teamId),
            'gateways' => $payments->available(),
            // The platform's own workspaces pay the services directly, so they never need credit.
            'isPlatform' => $credits->isPlatformTeam($teamId),
            'supportEmail' => config('calling.company.email'),
            'limits' => ['min' => PaymentController::MIN, 'max' => PaymentController::MAX],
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
