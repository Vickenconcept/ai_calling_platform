<?php

use App\Providers\AppServiceProvider;
use App\Providers\CallingServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    CallingServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
];
