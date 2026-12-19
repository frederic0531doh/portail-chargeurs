<?php

use App\Providers\AdminServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PortailServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    PortailServiceProvider::class,
    AdminServiceProvider::class,
];
