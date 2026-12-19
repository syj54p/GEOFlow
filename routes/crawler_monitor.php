<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CrawlerMonitorAdminController;
use Illuminate\Support\Facades\Route;

/*
| 全网 AI 爬虫遥测监管后台路由。
|
| 由 App\Providers\CrawlerMonitorServiceProvider 挂载，不改动 routes/web.php。
| 只读页（全网总览与未归属隔离桶）对全部管理员开放，聚合口径全部复用 CrawlerMonitorQueryService。
*/

$adminPrefix = trim((string) config('geoflow.admin_base_path', '/geo_admin'), '/');

Route::prefix($adminPrefix)->name('admin.')->middleware(['admin.locale'])->group(function (): void {
    Route::middleware(['admin.auth', 'admin.activity', 'admin.recent'])
        ->prefix('crawler-monitor')
        ->name('crawler-monitor.')
        ->group(function (): void {
            Route::get('/', [CrawlerMonitorAdminController::class, 'index'])->name('index');
            Route::get('unmatched', [CrawlerMonitorAdminController::class, 'unmatched'])->name('unmatched');
        });
});
