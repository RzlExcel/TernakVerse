<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Inertia\ServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    ServiceProvider::class,
];
