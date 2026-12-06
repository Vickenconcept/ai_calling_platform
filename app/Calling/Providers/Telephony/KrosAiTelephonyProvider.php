<?php

namespace App\Calling\Providers\Telephony;

/** STUB. KrosAI advertises +234 numbers and Retell support; confirm API/SIP details with them before wiring. */
class KrosAiTelephonyProvider extends StubTelephonyProvider
{
    public function key(): string
    {
        return 'krosai';
    }

    public function label(): string
    {
        return 'KrosAI';
    }

    public function capabilities(): array
    {
        return ['search' => false, 'purchase' => false, 'direct_calls' => false, 'sip' => true, 'countries' => ['NG']];
    }
}
