<?php

namespace App\Calling\Providers\Telephony;

/** STUB. Signals by PressOne: Nigeria-focused carrier reachable over SIP. Pending contract and API docs. */
class PressOneSignalsTelephonyProvider extends StubTelephonyProvider
{
    public function key(): string
    {
        return 'pressone';
    }

    public function label(): string
    {
        return 'Signals by PressOne';
    }

    public function capabilities(): array
    {
        return ['search' => false, 'purchase' => false, 'direct_calls' => false, 'sip' => true, 'countries' => ['NG']];
    }
}
