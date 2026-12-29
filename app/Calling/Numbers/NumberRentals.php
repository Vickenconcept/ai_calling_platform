<?php

namespace App\Calling\Numbers;

use App\Calling\Billing\Credits;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\UsageEntry;
use App\Models\User;
use App\Notifications\NumberRentOverdue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The monthly rent of numbers held on the platform's own carrier account. The first month is charged when the
 * number is bought and every month after that on the same day. Without enough credit the number rests, and is never
 * given up by itself: it is charged and used again as soon as credit is added.
 */
class NumberRentals
{
    public function __construct(private readonly Credits $credits) {}

    /** Setup fee and first month. Safe to call again: a number that has started is not charged twice. */
    public function start(PhoneNumber $number): void
    {
        if ($number->source !== 'managed' || $number->monthly_cost_cents <= 0) {
            return;
        }

        DB::transaction(function () use ($number) {
            $locked = PhoneNumber::withoutGlobalScopes()->lockForUpdate()->find($number->id);
            if (! $locked || $locked->rent_paid_until) {
                return;
            }
            $locked->update(['rent_paid_until' => now()->addMonthNoOverflow()]);
            $setup = (int) $locked->setup_cost_cents;
            $this->charge($locked, $locked->monthly_cost_cents + $setup, 'first month'.($setup ? ' and setup' : ''));
        });
        $number->refresh();
    }

    /** Charges every number whose month is over. One number failing does not stop the others. */
    public function renewDue(): void
    {
        $due = PhoneNumber::withoutGlobalScopes()->where('source', 'managed')->where('monthly_cost_cents', '>', 0)
            ->whereNotNull('provider_number_id')->where('rent_paid_until', '<=', now());

        foreach ($due->lazyById(100) as $number) {
            try {
                $this->renew($number);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function renew(PhoneNumber $number): void
    {
        $restingNow = DB::transaction(function () use ($number) {
            $locked = PhoneNumber::withoutGlobalScopes()->lockForUpdate()->find($number->id);
            if (! $locked || $locked->rent_paid_until->isFuture()) {
                return false; // another worker was here first
            }

            $affordable = config('calling.billing.allow_negative_balance') || $this->isPlatformTeam($locked->team_id)
                || $this->credits->balanceCents($locked->team_id) >= $locked->monthly_cost_cents;
            if (! $affordable) {
                $first = $locked->rent_overdue_since === null;
                $locked->update(['rent_overdue_since' => $locked->rent_overdue_since ?? now()]);

                return $first;
            }

            $from = $locked->rent_paid_until;
            $locked->update(['rent_paid_until' => $from->addMonthNoOverflow(), 'rent_overdue_since' => null]);
            $this->charge($locked, $locked->monthly_cost_cents, 'month from '.$from->format('j M Y'));

            return false;
        });

        if ($restingNow) {
            $team = Team::query()->find($number->team_id);
            $team?->owner()?->notify(new NumberRentOverdue($number->e164, $number->monthly_cost_cents, $team->slug));
        }
    }

    /** The platform pays the carrier directly, so its administrators' workspaces need no credit for numbers. */
    public function isPlatformTeam(int $teamId): bool
    {
        return (bool) Team::query()->find($teamId)?->members->contains(fn (User $user) => $user->isPlatformAdmin());
    }

    private function charge(PhoneNumber $number, int $cents, string $what): void
    {
        if ($this->isPlatformTeam($number->team_id)) {
            return;
        }
        UsageEntry::withoutGlobalScopes()->create([
            'team_id' => $number->team_id, 'type' => 'number_rental', 'quantity' => 1,
            'amount_cents' => -$cents, 'description' => "Number {$number->e164}, {$what}",
        ]);
    }
}
