<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Payments\Payments;
use App\Calling\Payments\PlanRenewals;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\UsageEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request, Credits $credits, Payments $payments, Plans $plans): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $now = $plans->current($teamId);
        $monthStart = now()->startOfMonth();
        $minutes = UsageEntry::query()->where('type', 'call_minutes')->where('created_at', '>=', $monthStart);

        return Inertia::render('calling/Billing', [
            'balanceCents' => $credits->balanceCents($teamId),
            'gateways' => $payments->available(),
            'plans' => $plans->onOffer()->map($plans->present(...))->values(),
            'subscription' => $now ? [
                'plan' => $plans->present($now->plan),
                'price_cents' => $now->price_cents,
                'credit_cents' => $now->credit_cents,
                'past_due' => $now->status === 'past_due' || $now->monthIsOver(),
                'ends_at' => $now->current_period_end->toIso8601String(),
                'cancelled' => $now->cancelled_at !== null,
                'next' => $now->nextPlan ? $now->nextPlan->only(['id', 'name', 'price_cents']) : null,
                'card' => $now->card ? ['last4' => $now->card['last4'] ?? null, 'brand' => $now->card['brand'] ?? null] : null,
            ] : null,
            'needsPlan' => $plans->needsPlan($teamId),
            'graceDays' => PlanRenewals::GRACE_DAYS,
            'canManagePlan' => (bool) $request->user()->teamRole($request->attributes->get('team'))?->isAtLeast(TeamRole::Admin),
            // The platform's own workspaces pay the services directly, so they never need credit.
            'isPlatform' => $credits->isPlatformTeam($teamId),
            'supportEmail' => config('calling.company.email'),
            'limits' => ['min' => PaymentController::MIN, 'max' => PaymentController::MAX],
            'pricePerMinuteCents' => $plans->pricePerMinute($teamId),
            'month' => [
                'calls' => Call::query()->countsAsCall()->where('created_at', '>=', $monthStart)->count(),
                'minutes' => (float) (clone $minutes)->sum('quantity'),
                'spentCents' => -1 * (int) (clone $minutes)->sum('amount_cents'),
            ],
            'entries' => UsageEntry::query()->latest()->limit(30)->get(['id', 'type', 'quantity', 'amount_cents', 'description', 'created_at']),
        ]);
    }
}
