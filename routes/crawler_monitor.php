<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CrawlerMonitorAdminController;
use App\Http\Controllers\Admin\CrawlerServerAdminController;
use App\Http\Controllers\Admin\CrawlerSiteAdminController;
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
            Route::get('daily.csv', [CrawlerMonitorAdminController::class, 'export'])->name('export');
            Route::get('unmatched', [CrawlerMonitorAdminController::class, 'unmatched'])->name('unmatched');
            Route::prefix('servers')->name('servers.')->where(['serverId' => '[1-9][0-9]{0,17}'])->group(function (): void {
                Route::get('/', [CrawlerServerAdminController::class, 'index'])->name('index');
                Route::middleware('admin.super')->group(function (): void {
                    Route::get('create', [CrawlerServerAdminController::class, 'create'])->name('create');
                    Route::post('/', [CrawlerServerAdminController::class, 'store'])->middleware('throttle:10,1')->name('store');
                    Route::get('{serverId}/edit', [CrawlerServerAdminController::class, 'edit'])->name('edit');
                    Route::patch('{serverId}', [CrawlerServerAdminController::class, 'update'])->name('update');
                    Route::get('{serverId}/deployment', [CrawlerServerAdminController::class, 'deployment'])->name('deployment');
                    Route::post('{serverId}/rotate-token', [CrawlerServerAdminController::class, 'rotate'])->middleware('throttle:10,1')->name('rotate');
                });
            });
            Route::prefix('sites')->name('sites.')->where(['monitoredSiteId' => '[1-9][0-9]{0,17}'])->group(function (): void {
                Route::get('/', [CrawlerSiteAdminController::class, 'index'])->name('index');
                Route::middleware('admin.super')->group(function (): void {
                    Route::get('create', [CrawlerSiteAdminController::class, 'create'])->name('create');
                    Route::post('/', [CrawlerSiteAdminController::class, 'store'])->name('store');
                    Route::get('{monitoredSiteId}/edit', [CrawlerSiteAdminController::class, 'edit'])->name('edit');
                    Route::patch('{monitoredSiteId}', [CrawlerSiteAdminController::class, 'update'])->name('update');
                    Route::delete('{monitoredSiteId}', [CrawlerSiteAdminController::class, 'destroy'])->name('destroy');
                });
            });
        });
});
