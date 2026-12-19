<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * 爬虫遥测监管模块的独立挂载点：只负责路由装载，不改动 routes/web.php。
 */
class CrawlerMonitorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/crawler_monitor.php'));
    }
}
