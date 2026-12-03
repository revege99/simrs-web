<?php

use App\Providers\AppServiceProvider;
use App\Providers\DevDebugServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    DevDebugServiceProvider::class,
    FortifyServiceProvider::class,
];
