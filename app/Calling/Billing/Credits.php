<?php

namespace App\Calling\Billing;

use App\Models\Call;
use App\Models\Team;
use App\Models\UsageEntry;

/** Balance in cents = sum of the usage ledger (grants positive, charges negative). */
class Credits
{
    public function balanceCents(int $teamId): int
    {
        return (int) UsageEntry::withoutGlobalScopes()->where('team_id', $teamId)->sum('amount_cents');
    }

    public function hasCredit(int $teamId): bool
    {
        return config('calling.billing.allow_negative_balance') || $this->isPlatformTeam($teamId) || $this->balanceCents($teamId) > 0 || app(Trial::class)->covers($teamId);
    }

    /**
     * Whether there is credit for one more campaign call. Calls already on their way hold a minute each, so a
     * nearly empty balance cannot start many calls at once.
     */
    public function coversAnotherCall(int $teamId, ?int $ignoreCallId = null): bool
    {
        if (config('calling.billing.allow_negative_balance') || $this->isPlatformTeam($teamId) || app(Trial::class)->covers($teamId)) {
            return true;
        }
        $balance = $this->balanceCents($teamId);
        if ($balance <= 0) {
            return false;
        }
        $onTheWay = Call::withoutGlobalScopes()->active()->where('team_id', $teamId)->where('is_test', false)
            ->when($ignoreCallId, fn ($q) => $q->whereKeyNot($ignoreCallId))->count();

        return $balance >= ($onTheWay + 1) * (int) config('calling.billing.price_cents_per_minute');
    }

    /**
     * How long one call may last with what is left, shared fairly with the calls already going. Null when nothing
     * limits it. Never under a minute: a call that was allowed to start is not cut off at once.
     */
    public function affordableSeconds(int $teamId, ?int $callId = null): ?int
    {
        $price = (int) config('calling.billing.price_cents_per_minute');
        if (config('calling.billing.allow_negative_balance') || $this->isPlatformTeam($teamId)) {
            return null;
        }

        $trial = app(Trial::class)->status($teamId);
        if ($trial && $trial['active']) {
            if ($trial['minutes_limit'] === 0) {
                return null;
            }
            $minutes = $trial['minutes_limit'] - $trial['minutes_used'];
        } elseif ($price > 0) {
            $minutes = intdiv(max(0, $this->balanceCents($teamId)), $price);
        } else {
            return null;
        }
        $others = Call::withoutGlobalScopes()->active()->where('team_id', $teamId)->when($callId, fn ($q) => $q->whereKeyNot($callId))->count();

        return max(1, intdiv($minutes, $others + 1)) * 60;
    }

    /** The platform's own workspaces: its owner is the administrator, who pays the services directly. */
    public function isPlatformTeam(int $teamId): bool
    {
        return (bool) Team::query()->find($teamId)?->owner()?->isPlatformAdmin();
    }

    /** Takes back credit given by mistake. */
    public function remove(int $teamId, int $cents, string $description): UsageEntry
    {
        return UsageEntry::withoutGlobalScopes()->create([
            'team_id' => $teamId, 'type' => 'adjustment', 'quantity' => 0, 'amount_cents' => -abs($cents), 'description' => $description,
        ]);
    }

    public function grant(int $teamId, int $cents, string $description = 'Credit'): UsageEntry
    {
        return UsageEntry::withoutGlobalScopes()->create([
            'team_id' => $teamId, 'type' => 'credit_grant', 'quantity' => 0, 'amount_cents' => abs($cents), 'description' => $description,
        ]);
    }
}
