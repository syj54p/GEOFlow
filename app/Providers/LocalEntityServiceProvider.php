<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * 线下实体模块的独立挂载点：只负责路由装载，不改动 routes/web.php。
 *
 * 前台公开页与后台主数据页共用同一套投影与对账服务，路由拆在 routes/local_entity.php，
 * 便于并行开发时把该模块的改动收在新增文件内。
 */
class LocalEntityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/local_entity.php'));
    }
}
