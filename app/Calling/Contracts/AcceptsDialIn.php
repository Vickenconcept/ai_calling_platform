<?php

namespace App\Calling\Contracts;

use App\Calling\Data\CallRequest;
use App\Calling\Data\DialIn;
use App\Calling\Exceptions\ProviderException;

/**
 * A voice service that can take a call someone else places: it is told about the call first, then the
 * carrier dials the address it returns. Used for carriers that connect calls by API, not by SIP trunk.
 */
interface AcceptsDialIn
{
    /** @throws ProviderException */
    public function registerCall(CallRequest $request): DialIn;
}
