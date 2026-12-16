<?php

namespace App\Calling\Data;

final readonly class AvailableNumber
{
    /** @param  list<string>  $capabilities */
    public function __construct(
        public string $e164,
        public string $country,
        public string $type = 'mobile',
        public int $monthlyCostCents = 0,
        public int $setupCostCents = 0,
        public array $capabilities = ['voice'],
        public ?string $providerOfferId = null,
        /** Our idempotency reference for the order, for carriers that accept one. */
        public ?string $reference = null,
    ) {}
}
