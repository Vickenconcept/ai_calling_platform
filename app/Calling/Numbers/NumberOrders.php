<?php

namespace App\Calling\Numbers;

use App\Calling\Contracts\VerifiesIdentity;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Registry\ProviderRegistry;
use App\Models\NumberOrder;
use App\Models\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Numbers in countries that ask for identity documents. The customer sends them on the carrier's
 * page, the carrier assigns a number after review, and it is then connected like any other.
 */
class NumberOrders
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly NumberProvisioner $numbers,
        private readonly NumberRentals $rentals,
    ) {}

    public function start(int $teamId, string $carrierKey, string $country, string $type, string $returnUrl): NumberOrder
    {
        $this->numbers->assertOffered($carrierKey, $country);
        $carrier = $this->registry->telephonyFor($teamId, $carrierKey);
        if (! config('calling.numbers.allow_purchase') || ! $carrier instanceof VerifiesIdentity
            || ! in_array($type, $carrier->typesNeedingDocuments($country), true)) {
            throw new NumberSetupException('That kind of number is not available in this country.');
        }

        // An unused page is handed out again rather than starting a second order.
        $unused = NumberOrder::withoutGlobalScopes()->where('team_id', $teamId)->where('country', $country)->where('number_type', $type)
            ->where('status', NumberOrder::AWAITING_DOCUMENTS)->where('expires_at', '>', now()->addHour())->latest('id')->first();
        if ($unused) {
            return $unused;
        }

        if (! $this->registry->configFor($teamId, ProviderKind::Telephony, $carrierKey)->isByo()) {
            $this->numbers->assertCanAfford($teamId, (int) config('calling.numbers.monthly_fee_cents'));
        }

        $reference = "aicp-kyc-t{$teamId}-".Str::lower((string) Str::ulid());
        $link = $carrier->createVerificationLink($country, $type, $reference, $returnUrl);

        return NumberOrder::create([
            'team_id' => $teamId, 'telephony_provider' => $carrierKey, 'country' => $country, 'number_type' => $type,
            'reference' => $reference, 'verification_url' => $link['url'],
            'expires_at' => $link['expires_at'] ?? now()->addDays(7), 'status' => NumberOrder::AWAITING_DOCUMENTS,
        ]);
    }

    /** Brings open orders up to date. One workspace or carrier failing does not stop the others. */
    public function sync(): void
    {
        // One run at a time: a number must not be set up twice.
        Cache::lock('calling:number-orders', 300)->get(function () {
            NumberOrder::withoutGlobalScopes()->open()->get()
                ->groupBy(fn (NumberOrder $o) => $o->team_id.':'.$o->telephony_provider)
                ->each(function ($orders) {
                    try {
                        $first = $orders->first();
                        $carrier = $this->registry->telephonyFor($first->team_id, $first->telephony_provider);
                        if ($carrier instanceof VerifiesIdentity) {
                            $found = $carrier->ordersByReference();
                            $orders->each(fn (NumberOrder $o) => $this->apply($o, $found[$o->reference] ?? null));
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }
                });
        });
    }

    /** @param  array{id: string, e164: ?string, status: string, action_needed: bool, note: ?string}|null  $found */
    private function apply(NumberOrder $order, ?array $found): void
    {
        if ($found === null) {
            if ($order->status === NumberOrder::AWAITING_DOCUMENTS && $order->expires_at?->isPast()) {
                $order->update(['status' => NumberOrder::EXPIRED]);
            }

            return;
        }

        if ($found['status'] !== 'active' || $found['e164'] === null) {
            $order->update([
                'note' => $found['note'],
                'status' => match (true) {
                    in_array($found['status'], ['regulatory_declined', 'suspended', 'releasing', 'released'], true) => NumberOrder::DECLINED,
                    $found['action_needed'] => NumberOrder::ACTION_NEEDED,
                    default => NumberOrder::IN_REVIEW,
                },
            ]);

            return;
        }

        if (PhoneNumber::withoutGlobalScopes()->where('e164', $found['e164'])->exists()) {
            $order->update(['status' => NumberOrder::READY, 'e164' => $found['e164'], 'note' => null]);

            return;
        }

        $byo = $this->registry->configFor($order->team_id, ProviderKind::Telephony, $order->telephony_provider)->isByo();
        $number = PhoneNumber::withoutGlobalScopes()->create([
            'team_id' => $order->team_id, 'e164' => $found['e164'], 'country' => $order->country,
            'telephony_provider' => $order->telephony_provider, 'provider_number_id' => $found['id'],
            'source' => $byo ? 'purchased' : 'managed', 'monthly_cost_cents' => (int) config('calling.numbers.monthly_fee_cents'),
            'status' => 'connecting',
        ]);
        // Closed only once the number is kept, so a failure in between is picked up on the next round.
        $order->update(['status' => NumberOrder::READY, 'e164' => $found['e164'], 'note' => null]);
        $this->rentals->start($number);
        $this->numbers->queueConnect($number);
    }
}
