<?php

namespace App\Calling\Providers\Telephony;

/** STUB. Vonage: broad inventory, but Nigerian number availability must be verified before relying on it. */
class VonageTelephonyProvider extends StubTelephonyProvider
{
    public function key(): string
    {
        return 'vonage';
    }

    public function label(): string
    {
        return 'Vonage';
    }

    public function capabilities(): array
    {
        return ['search' => true, 'purchase' => true, 'direct_calls' => true, 'sip' => true, 'countries' => []];
    }
}
