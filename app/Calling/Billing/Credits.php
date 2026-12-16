<?php

namespace App\Calling\Billing;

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

    public function grant(int $teamId, int $cents, string $description = 'Credit'): UsageEntry
    {
        return UsageEntry::withoutGlobalScopes()->create([
            'team_id' => $teamId, 'type' => 'credit_grant', 'quantity' => 0, 'amount_cents' => abs($cents), 'description' => $description,
        ]);
    }
}
