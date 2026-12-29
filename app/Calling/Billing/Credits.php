<?php

namespace App\Calling\Billing;

use App\Models\Call;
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
        return config('calling.billing.allow_negative_balance') || $this->balanceCents($teamId) > 0 || app(Trial::class)->covers($teamId);
    }

    /**
     * Whether there is credit for one more campaign call. Calls already on their way hold a minute each, so a
     * nearly empty balance cannot start many calls at once.
     */
    public function coversAnotherCall(int $teamId, ?int $ignoreCallId = null): bool
    {
        if (config('calling.billing.allow_negative_balance') || app(Trial::class)->covers($teamId)) {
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

    public function grant(int $teamId, int $cents, string $description = 'Credit'): UsageEntry
    {
        return UsageEntry::withoutGlobalScopes()->create([
            'team_id' => $teamId, 'type' => 'credit_grant', 'quantity' => 0, 'amount_cents' => abs($cents), 'description' => $description,
        ]);
    }
}
