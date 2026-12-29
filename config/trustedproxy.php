<?php

return [
    // Without this, everyone behind a proxy looks like one visitor, and shares one sign-in and request limit.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
