<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\LocalEntityAdminController;
use App\Http\Controllers\Site\LocationController;
use Illuminate\Support\Facades\Route;

/*
| 线下实体（门店/工厂/服务网点）路由。
|
| 由 App\Providers\LocalEntityServiceProvider 挂载，不改动 routes/web.php：
| 前台 /locations 走 site.* 中间件，后台 {adminPrefix}/local-entities 走 admin.* 中间件。
| 公开页只读已发布快照，结构化数据与页面文案共用同一投影。
*/

$adminPrefix = trim((string) config('geoflow.admin_base_path', '/geo_admin'), '/');

Route::middleware(['site.locale', 'site.view_log'])->group(function (): void {
    Route::get('/locations', [LocationController::class, 'index'])->name('site.locations');
    Route::get('/locations/{slug}', [LocationController::class, 'show'])
        ->where('slug', '[A-Za-z0-9_-]+')
        ->name('site.locations.show');
    Route::get('/sitemaps/locations.xml', [LocationController::class, 'sitemap'])->name('site.locations.sitemap');
});

Route::prefix($adminPrefix)->name('admin.')->middleware(['admin.locale'])->group(function () {
    Route::middleware(['admin.auth', 'admin.activity', 'admin.recent'])
        ->prefix('local-entities')
        ->name('local-entities.')
        ->where(['entityId' => '[1-9][0-9]{0,17}'])
        ->group(function (): void {
            Route::get('/', [LocalEntityAdminController::class, 'index'])->name('index');
            Route::get('create', [LocalEntityAdminController::class, 'create'])->name('create');
            Route::post('create', [LocalEntityAdminController::class, 'store'])->name('store');
            Route::get('{entityId}', [LocalEntityAdminController::class, 'show'])->name('show');
            Route::get('{entityId}/edit', [LocalEntityAdminController::class, 'edit'])->name('edit');
            Route::post('{entityId}/update', [LocalEntityAdminController::class, 'update'])->name('update');
            Route::post('{entityId}/publish', [LocalEntityAdminController::class, 'publish'])->name('publish');
            Route::post('{entityId}/rollback', [LocalEntityAdminController::class, 'rollback'])->name('rollback');
            Route::post('{entityId}/audit', [LocalEntityAdminController::class, 'audit'])->name('audit');
            Route::post('{entityId}/confirmations/{group}', [LocalEntityAdminController::class, 'confirm'])
                ->where('group', '[a-z_]{1,40}')
                ->name('confirmations');
            Route::post('{entityId}/archive', [LocalEntityAdminController::class, 'archive'])->name('archive');
            Route::post('{entityId}/delete', [LocalEntityAdminController::class, 'destroy'])->name('delete');
        });
});
