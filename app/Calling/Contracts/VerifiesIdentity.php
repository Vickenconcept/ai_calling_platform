<?php

namespace App\Calling\Contracts;

use App\Calling\Exceptions\ProviderException;
use Illuminate\Support\Carbon;

/**
 * A carrier that sells numbers in countries which first ask for identity documents,
 * through a verification page it hosts.
 */
interface VerifiesIdentity
{
    /**
     * Number types in this country that need documents first. Empty when a number can be bought straight away.
     *
     * @return list<string>
     *
     * @throws ProviderException
     */
    public function typesNeedingDocuments(string $country): array;

    /**
     * @return array{url: string, expires_at: ?Carbon}
     *
     * @throws ProviderException
     */
    public function createVerificationLink(string $country, string $type, string $reference, string $returnUrl): array;

    /**
     * Where each ordered number stands, keyed by the reference it was ordered with.
     *
     * @return array<string, array{id: string, e164: ?string, status: string, action_needed: bool, note: ?string}>
     *
     * @throws ProviderException
     */
    public function ordersByReference(): array;
}
