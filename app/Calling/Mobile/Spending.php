<?php

namespace App\Calling\Mobile;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Billing\Trial;
use App\Models\Call;

/** What calls cost a workspace and how far its credit goes. */
class Spending
{
    public function __construct(private readonly Credits $credits, private readonly Plans $plans, private readonly Trial $trial) {}

    public function balance(int $teamId): int
    {
        return $this->credits->balanceCents($teamId);
    }

    /** During the free trial calls cost nothing, so an empty balance is not low. */
    public function isLow(int $teamId): bool
    {
        return ! $this->free($teamId) && $this->balance($teamId) < (int) config('calling.mobile.low_credit_cents');
    }

    /** @return array{endsAt: string|null, minutesLeft: int|null}|null null when there is no trial running; no minutes means no limit */
    public function trial(int $teamId): ?array
    {
        $trial = $this->trial->status($teamId);

        return $trial && $trial['active'] ? [
            'endsAt' => Format::moment(now()->parse($trial['ends_at'])),
            'minutesLeft' => $trial['minutes_limit'] ? max(0, $trial['minutes_limit'] - $trial['minutes_used']) : null,
        ] : null;
    }

    /** How many minutes a person called usually takes here, going by the last three months. */
    public function minutesPerPerson(int $teamId): float
    {
        $usual = Call::withoutGlobalScopes()->where('team_id', $teamId)->where('is_test', false)->where('direction', 'outbound')
            ->where('duration_seconds', '>', 0)->where('created_at', '>=', now()->subDays(90));

        return (clone $usual)->count() >= 20
            ? max(1.0, (float) $usual->avg('duration_seconds') / 60)
            : (float) config('calling.mobile.estimated_minutes');
    }

    /** @return array{cost: int, shortfall: int|null} in cents */
    public function estimate(int $teamId, int $people): array
    {
        $minutes = (int) ceil($people * $this->minutesPerPerson($teamId));
        $trial = $this->trial($teamId);
        if ($trial) {
            $minutes = $trial['minutesLeft'] === null ? 0 : max(0, $minutes - $trial['minutesLeft']);
        }
        $cost = $this->credits->isPlatformTeam($teamId) ? 0 : $minutes * $this->plans->pricePerMinute($teamId);
        $short = $cost - max(0, $this->balance($teamId));

        return ['cost' => $cost, 'shortfall' => $short > 0 && ! config('calling.billing.allow_negative_balance') ? $short : null];
    }

    /** Null when nothing limits it. */
    public function callsLeft(int $teamId): ?int
    {
        $price = $this->plans->pricePerMinute($teamId);
        $trial = $this->trial($teamId);
        if ($this->credits->isPlatformTeam($teamId) || $price <= 0 || ($trial && $trial['minutesLeft'] === null)) {
            return null;
        }
        $minutes = ($trial['minutesLeft'] ?? 0) + intdiv(max(0, $this->balance($teamId)), $price);

        return (int) floor($minutes / $this->minutesPerPerson($teamId));
    }

    private function free(int $teamId): bool
    {
        return $this->trial->covers($teamId) || $this->credits->isPlatformTeam($teamId);
    }
}
