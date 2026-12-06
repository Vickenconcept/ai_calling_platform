<?php

use App\Providers\AppServiceProvider;
use App\Providers\CallingServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CallingServiceProvider::class,
];
