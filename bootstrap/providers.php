<?php

use App\Providers\AppServiceProvider;
use App\Providers\CrawlerMonitorServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\LocalEntityServiceProvider;
use App\Providers\SkillIntegrationServiceProvider;

return [
    AppServiceProvider::class,
    CrawlerMonitorServiceProvider::class,
    HorizonServiceProvider::class,
    LocalEntityServiceProvider::class,
    SkillIntegrationServiceProvider::class,
];
