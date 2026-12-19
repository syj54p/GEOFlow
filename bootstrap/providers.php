<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\LocalEntityServiceProvider;
use App\Providers\SkillIntegrationServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    LocalEntityServiceProvider::class,
    SkillIntegrationServiceProvider::class,
];
