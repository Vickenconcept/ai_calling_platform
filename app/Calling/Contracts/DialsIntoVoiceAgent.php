<?php

namespace App\Calling\Contracts;

use App\Calling\Data\CallRequest;
use App\Calling\Data\DialIn;
use App\Calling\Exceptions\ProviderException;

/** A carrier that places the call itself, then connects it to the voice service's SIP address. */
interface DialsIntoVoiceAgent
{
    /** True when this carrier has what it needs to place calls this way. */
    public function dialsIn(): bool;

    /**
     * Starts the call to the person; once they answer, the carrier connects it to the target.
     *
     * @return string the carrier's id for the call
     *
     * @throws ProviderException
     */
    public function dialInto(CallRequest $request, DialIn $target): string;
}
