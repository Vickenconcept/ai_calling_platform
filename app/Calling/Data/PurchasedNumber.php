<?php

namespace App\Calling\Data;

final readonly class PurchasedNumber
{
    public function __construct(
        public string $providerNumberId,
        public string $e164,
        public string $country,
        public int $monthlyCostCents = 0,
        public ?SipTrunk $sipTrunk = null,
    ) {}
}
