<?php

/**
 * GEOFlow REST API 路由（Laravel 默认挂载在 /api 前缀下，本文件内为 v1 子路径）。
 *
 * 中间件：api.request_id 注入/透传 X-Request-Id；api.auth 校验 Bearer；
 * api.scope:* 校验 Sanctum token abilities。幂等写操作在控制器内按 route_key 处理。
 *
 * @see bak/api/v1/index.php 遗留单入口对照
 */

use App\Http\Controllers\Api\SkillController;
use App\Http\Controllers\Api\V1\AccountTaskController;
use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandMonitorApiController;
use App\Http\Controllers\Api\V1\BrowserDeviceAuthorizationController;
use App\Http\Controllers\Api\V1\BrowserManualPublicationController;
use App\Http\Controllers\Api\V1\BrowserSessionController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CrawlerIngestController;
use App\Http\Controllers\Api\V1\CrawlerMonitorApiController;
use App\Http\Controllers\Api\V1\GeoDiagnosisController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\LocalEntityController;
use App\Http\Controllers\Api\V1\ManagementOperationController;
use App\Http\Controllers\Api\V1\ManagementSessionController;
use App\Http\Controllers\Api\V1\ManagementSiteController;
use App\Http\Controllers\Api\V1\ManagementUpdaterController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\ThemeWorkspaceController;
use App\Http\Middleware\AuthenticateAccountSession;
use Illuminate\Support\Facades\Route;

// 实际路径形如：/api/v1/...
Route::prefix('v1')
    ->middleware(['api.request_id'])
    ->group(function (): void {
        Route::get('management/theme-previews/{workspace}/{revision}/{sitePath?}', [ThemeWorkspaceController::class, 'previewFrame'])
            ->whereUuid(['workspace', 'revision'])->where('sitePath', '.*')->middleware(['throttle:60,1,theme-preview:', 'site.locale'])->name('api.v1.theme-preview');
        Route::get('management/theme-preview-assets/{workspace}/{revision}/{assetPath}', [ThemeWorkspaceController::class, 'previewAsset'])
            ->whereUuid(['workspace', 'revision'])->where('assetPath', '.*')->middleware('throttle:120,1,theme-preview-asset:')->name('api.v1.theme-preview-asset');
        // 公开：管理员登录，返回 API Token（无需 Bearer）
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:admin-login')->name('api.v1.auth.login');

        // 外部客户生产机 AI 爬虫日志批量接收网关（独立采集 Token 鉴权，不走 Sanctum / api.tenant）
        Route::post('crawler-telemetry/ingest', [CrawlerIngestController::class, 'ingest'])
            ->middleware(['api.recovery', 'crawler.ingest_auth', 'throttle:crawler-ingest'])
            ->name('api.v1.crawler-telemetry.ingest');

        Route::prefix('management/account')->controller(AccountTaskController::class)->group(function (): void {
            Route::post('sessions', 'login')->middleware('throttle:admin-login')->name('api.v1.account.login');
            Route::middleware([AuthenticateAccountSession::class, 'api.recovery'])->group(function (): void {
                Route::get('session', 'session');
                Route::post('actions', 'action');
                Route::post('logout', 'logout');
                Route::get('projects', 'projects');
                Route::get('regions', 'regions');
                Route::get('tasks', 'tasks');
                Route::get('receipts/{requestId}', 'receipt');
                Route::prefix('tasks/{taskId}')->whereNumber('taskId')->group(function (): void {
                    Route::get('/', 'show');
                    Route::post('access-review', 'review');
                    Route::post('preview', 'preview');
                    Route::post('update', 'update');
                    Route::post('enqueue', 'enqueue');
                });
            });
        });

        Route::middleware(['browser.protocol'])
            ->prefix('browser-operations')
            ->group(function (): void {
                Route::post('device-authorizations', [BrowserDeviceAuthorizationController::class, 'store'])
                    ->middleware('throttle:5,1');
                Route::post('device-token', [BrowserDeviceAuthorizationController::class, 'token'])
                    ->middleware('throttle:30,1');
            });

        // 需有效 Token + 对应 scope
        Route::middleware(['api.auth', 'api.recovery'])->group(function (): void {
            Route::prefix('management/updater')->name('api.v1.management.updater.')->group(function (): void {
                Route::get('status', [ManagementUpdaterController::class, 'status'])->name('status');
                Route::get('recovery-points', [ManagementUpdaterController::class, 'recoveryPoints'])->name('recovery-points');
                Route::post('plans', [ManagementUpdaterController::class, 'plan'])->middleware('throttle:5,1,updater-plans:')->name('plans');
                Route::post('operations', [ManagementUpdaterController::class, 'submit'])->middleware('throttle:10,1,updater-submit:')->name('submit');
                Route::get('requests/{requestId}', [ManagementUpdaterController::class, 'lookup'])->where('requestId', '[A-Za-z0-9][A-Za-z0-9._-]{7,127}')->name('lookup');
                Route::get('operations/{operationId}', [ManagementUpdaterController::class, 'operation'])->where('operationId', '[0-9]{8}T[0-9]{6}\.[0-9]{9}Z-[a-f0-9]{16}')->name('operation');
            });
            Route::get('capabilities', [ManagementSessionController::class, 'capabilities'])->name('api.v1.capabilities');
            Route::get('auth/session', [ManagementSessionController::class, 'show'])->name('api.v1.auth.session');
            Route::post('auth/logout', [ManagementSessionController::class, 'destroy'])->name('api.v1.auth.logout');
            Route::get('management/sites', [ManagementSiteController::class, 'index'])->middleware('api.scope:sites:read');
            Route::get('management/sites/{site}', [ManagementSiteController::class, 'show'])->middleware('api.scope:sites:read');
            Route::get('management/operations/lookup', [ManagementOperationController::class, 'lookup']);
            Route::get('management/operations/{operation}', [ManagementOperationController::class, 'show'])->whereUuid('operation');
            Route::prefix('management')->middleware('throttle:60,1,theme-management:')->group(function (): void {
                Route::get('themes', [ThemeWorkspaceController::class, 'themes']);
                Route::get('theme-contract', [ThemeWorkspaceController::class, 'contract']);
                Route::post('theme-workspaces', [ThemeWorkspaceController::class, 'store']);
                Route::get('theme-workspaces/{workspace}', [ThemeWorkspaceController::class, 'show'])->whereUuid('workspace');
                Route::get('theme-workspaces/{workspace}/contract', [ThemeWorkspaceController::class, 'contract'])->whereUuid('workspace');
                Route::post('theme-workspaces/{workspace}/discard', [ThemeWorkspaceController::class, 'discard'])->whereUuid('workspace');
                Route::get('theme-workspaces/{workspace}/files', [ThemeWorkspaceController::class, 'file'])->whereUuid('workspace');
                Route::post('theme-workspaces/{workspace}/changes', [ThemeWorkspaceController::class, 'change'])->whereUuid('workspace');
                Route::post('theme-workspaces/{workspace}/code-authorizations', [ThemeWorkspaceController::class, 'authorizeCode'])->whereUuid('workspace')->middleware('throttle:5,1,theme-code-authorization:');
                Route::post('theme-workspaces/{workspace}/previews', [ThemeWorkspaceController::class, 'preview'])->whereUuid('workspace');
            });
            Route::middleware(['browser.protocol', 'api.scope:browser-operations:read'])
                ->prefix('browser-operations')
                ->group(function (): void {
                    Route::get('session', [BrowserSessionController::class, 'show'])->middleware('throttle:120,1');
                    Route::delete('session', [BrowserSessionController::class, 'destroy'])
                        ->middleware(['api.scope:browser-operations:execute', 'throttle:30,1'])->name('api.v1.browser-session.logout');
                });

            Route::middleware(['browser.protocol', 'api.scope:browser-operations:read'])
                ->prefix('manual-publications')
                ->group(function (): void {
                    Route::get('/', [BrowserManualPublicationController::class, 'index'])->middleware('throttle:120,1');
                    Route::get('{manualPublicationId}', [BrowserManualPublicationController::class, 'show'])->whereNumber('manualPublicationId')->middleware('throttle:120,1');
                    Route::middleware('api.scope:browser-operations:execute')->group(function (): void {
                        Route::middleware('throttle:30,1')->group(function (): void {
                            Route::post('{manualPublicationId}/claim', [BrowserManualPublicationController::class, 'claim'])->whereNumber('manualPublicationId');
                            Route::post('{manualPublicationId}/heartbeat', [BrowserManualPublicationController::class, 'heartbeat'])->whereNumber('manualPublicationId');
                            Route::post('{manualPublicationId}/release', [BrowserManualPublicationController::class, 'release'])->whereNumber('manualPublicationId');
                            Route::post('{manualPublicationId}/receipt', [BrowserManualPublicationController::class, 'receipt'])->whereNumber('manualPublicationId');
                        });
                    });
                });
            // catalog:read — 下拉元数据（模型、提示词、库、作者、分类等）
            Route::get('catalog', [CatalogController::class, 'show'])->middleware('api.scope:catalog:read');

            // tasks:* — 任务 CRUD、启停、入队、子 Job 列表（知识库绑定需租户校验）
            Route::middleware('api.tenant')->group(function (): void {
                Route::get('tasks', [TaskController::class, 'index'])->middleware('api.scope:tasks:read');
                Route::post('tasks', [TaskController::class, 'store'])->middleware('api.scope:tasks:write');
                Route::get('tasks/{task}', [TaskController::class, 'show'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:read');
                Route::patch('tasks/{task}', [TaskController::class, 'update'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:write');
                Route::delete('tasks/{task}', [TaskController::class, 'destroy'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:write');
                Route::post('tasks/{task}/start', [TaskController::class, 'start'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:write');
                Route::post('tasks/{task}/stop', [TaskController::class, 'stop'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:write');
                Route::post('tasks/{task}/enqueue', [TaskController::class, 'enqueue'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:write');
                Route::get('tasks/{task}/jobs', [TaskController::class, 'jobs'])
                    ->whereNumber('task')
                    ->middleware('api.scope:tasks:read');
            });

            // jobs:read — 单条 task_runs 执行记录
            Route::get('jobs/{job}', [JobController::class, 'show'])
                ->whereNumber('job')
                ->middleware('api.scope:jobs:read');

            // materials:* — 后台素材库 CRUD 与库内条目管理（知识库需租户隔离）
            Route::middleware('api.tenant')->group(function (): void {
                Route::get('materials', [MaterialController::class, 'summary'])->middleware('api.scope:materials:read');
                Route::get('materials/{type}', [MaterialController::class, 'index'])->middleware('api.scope:materials:read');
                Route::post('materials/{type}', [MaterialController::class, 'store'])->middleware('api.scope:materials:write');
                Route::get('materials/{type}/{id}', [MaterialController::class, 'show'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:read');
                Route::patch('materials/{type}/{id}', [MaterialController::class, 'update'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:write');
                Route::delete('materials/{type}/{id}', [MaterialController::class, 'destroy'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:write');
                Route::get('materials/{type}/{id}/items', [MaterialController::class, 'items'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:read');
                Route::post('materials/{type}/{id}/items', [MaterialController::class, 'storeItem'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:write');
                Route::delete('materials/{type}/{id}/items', [MaterialController::class, 'destroyItems'])
                    ->whereNumber('id')
                    ->middleware('api.scope:materials:write');
            });

            // articles:* — 文章 CRUD、审核、发布、软删
            Route::get('articles', [ArticleController::class, 'index'])->middleware('api.scope:articles:read');
            Route::post('articles', [ArticleController::class, 'store'])
                ->middleware(['api.scope:articles:write', 'throttle:60,1']);
            Route::get('articles/{article}', [ArticleController::class, 'show'])
                ->whereNumber('article')
                ->middleware('api.scope:articles:read');
            Route::get('articles/{article}/ai-quality/status', [ArticleController::class, 'aiQualityStatus'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:read', 'throttle:120,1']);
            Route::patch('articles/{article}', [ArticleController::class, 'update'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:write', 'throttle:60,1']);
            Route::post('articles/{article}/review', [ArticleController::class, 'review'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:60,1']);
            Route::post('articles/{article}/publish', [ArticleController::class, 'publish'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:60,1']);
            Route::post('articles/{article}/schedule', [ArticleController::class, 'schedule'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:60,1']);
            Route::post('articles/{article}/hold', [ArticleController::class, 'hold'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:60,1']);
            Route::post('articles/{article}/ai-quality/recheck', [ArticleController::class, 'recheckAiQuality'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:api-ai-quality-manual']);
            Route::post('articles/{article}/ai-quality/override', [ArticleController::class, 'overrideAiQuality'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:30,1']);
            Route::post('articles/{article}/ai-quality/optimization', [ArticleController::class, 'startAiOptimization'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:publish', 'throttle:api-ai-quality-manual'])
                ->name('api.v1.articles.ai-quality.optimization.store');
            Route::get('articles/{article}/ai-quality/optimization/candidate', [ArticleController::class, 'latestAiOptimizationCandidate'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:read', 'throttle:120,1'])
                ->name('api.v1.articles.ai-quality.optimization.latest-candidate');
            Route::get('articles/{article}/ai-quality/optimization/{run}/candidate', [ArticleController::class, 'aiOptimizationCandidate'])
                ->whereNumber(['article', 'run'])
                ->middleware(['api.scope:articles:read', 'throttle:120,1'])
                ->name('api.v1.articles.ai-quality.optimization.candidate');
            Route::post('articles/{article}/ai-quality/optimization/{run}/apply', [ArticleController::class, 'applyAiOptimization'])
                ->whereNumber(['article', 'run'])
                ->middleware(['api.scope:articles:publish', 'throttle:api-ai-quality-manual'])
                ->name('api.v1.articles.ai-quality.optimization.apply');
            Route::post('articles/{article}/ai-quality/optimization/{run}/cancel', [ArticleController::class, 'cancelAiOptimization'])
                ->whereNumber(['article', 'run'])
                ->middleware(['api.scope:articles:publish', 'throttle:api-ai-quality-manual'])
                ->name('api.v1.articles.ai-quality.optimization.cancel');
            Route::post('articles/{article}/ai-quality/optimization/{run}/rollback', [ArticleController::class, 'rollbackAiOptimization'])
                ->whereNumber(['article', 'run'])
                ->middleware(['api.scope:articles:publish', 'throttle:api-ai-quality-manual'])
                ->name('api.v1.articles.ai-quality.optimization.rollback');
            Route::post('articles/{article}/trash', [ArticleController::class, 'trash'])
                ->whereNumber('article')
                ->middleware(['api.scope:articles:write', 'throttle:60,1']);

            // local-entities:* — 供外部桥接站点（如 df_geo_bridge）拉取已发布线下实体与 JSON-LD
            Route::get('local-entities', [LocalEntityController::class, 'index'])
                ->middleware('api.scope:articles:read')
                ->name('api.v1.local-entities.index');
            Route::get('local-entities/{entity}', [LocalEntityController::class, 'show'])
                ->where('entity', '[0-9A-Za-z_-]+')
                ->middleware('api.scope:articles:read')
                ->name('api.v1.local-entities.show');

            // skills:* — Skill 集成 API（yao-meta-skill）
            Route::prefix('skills')->name('api.v1.skills.')->group(function (): void {
                Route::get('/', [SkillController::class, 'index'])
                    ->middleware('api.scope:skills:read')
                    ->name('index');
                Route::post('/optimize', [SkillController::class, 'optimize'])
                    ->middleware(['api.scope:skills:write', 'throttle:30,1'])
                    ->name('optimize');
                Route::post('/evaluate', [SkillController::class, 'evaluate'])
                    ->middleware(['api.scope:skills:write', 'throttle:30,1'])
                    ->name('evaluate');
            });

            // ── 多租户 API：GEO 诊断（api.tenant 强制 site_id 上下文）──
            Route::middleware(['api.tenant', 'api.scope:geo-diagnosis:read'])->group(function (): void {
                Route::get('geo-diagnosis/dashboard', [GeoDiagnosisController::class, 'dashboard'])
                    ->name('api.v1.geo-diagnosis.dashboard');
                Route::get('articles/{articleId}/geo-diagnosis/latest', [GeoDiagnosisController::class, 'latest'])
                    ->whereNumber('articleId')
                    ->name('api.v1.geo-diagnosis.latest');
                Route::get('articles/{articleId}/geo-diagnosis/history', [GeoDiagnosisController::class, 'history'])
                    ->whereNumber('articleId')
                    ->name('api.v1.geo-diagnosis.history');
            });
            Route::post('articles/{articleId}/geo-diagnosis/run', [GeoDiagnosisController::class, 'run'])
                ->whereNumber('articleId')
                ->middleware(['api.tenant', 'api.scope:geo-diagnosis:write', 'throttle:30,1'])
                ->name('api.v1.geo-diagnosis.run');

            // ── 多租户 API：品牌监测（api.tenant 强制 site_id 上下文）──
            Route::middleware(['api.tenant', 'api.scope:brand-monitor:read'])->group(function (): void {
                Route::get('brand-monitor/visibility', [BrandMonitorApiController::class, 'visibility'])
                    ->name('api.v1.brand-monitor.visibility');
                Route::get('brand-monitor/sources', [BrandMonitorApiController::class, 'sources'])
                    ->name('api.v1.brand-monitor.sources');
                Route::get('brand-monitor/sentiment', [BrandMonitorApiController::class, 'sentiment'])
                    ->name('api.v1.brand-monitor.sentiment');
                Route::get('brand-monitor/keywords', [BrandMonitorApiController::class, 'keywords'])
                    ->name('api.v1.brand-monitor.keywords.index');
                Route::get('brand-monitor/platforms', [BrandMonitorApiController::class, 'platforms'])
                    ->name('api.v1.brand-monitor.platforms.index');
            });
            Route::middleware(['api.tenant', 'api.scope:brand-monitor:write'])->group(function (): void {
                Route::post('brand-monitor/visibility/refresh', [BrandMonitorApiController::class, 'refreshVisibility'])
                    ->middleware('throttle:10,1')
                    ->name('api.v1.brand-monitor.visibility.refresh');
                Route::post('brand-monitor/keywords', [BrandMonitorApiController::class, 'addKeyword'])
                    ->name('api.v1.brand-monitor.keywords.store');
                Route::delete('brand-monitor/keywords/{id}', [BrandMonitorApiController::class, 'removeKeyword'])
                    ->whereNumber('id')
                    ->name('api.v1.brand-monitor.keywords.destroy');
                Route::put('brand-monitor/platforms/{id}', [BrandMonitorApiController::class, 'updatePlatform'])
                    ->whereNumber('id')
                    ->name('api.v1.brand-monitor.platforms.update');
            });

            // ── 多租户 API：AI 爬虫监管只读面（api.tenant 强制 site_id 上下文）──
            Route::middleware(['api.tenant', 'api.scope:crawler-monitor:read'])
                ->prefix('crawler-monitor')
                ->name('api.v1.crawler-monitor.')
                ->group(function (): void {
                    Route::get('overview', [CrawlerMonitorApiController::class, 'overview'])->name('overview');
                    Route::get('bots', [CrawlerMonitorApiController::class, 'bots'])->name('bots');
                    Route::get('top-urls', [CrawlerMonitorApiController::class, 'topUrls'])->name('top-urls');
                });

            // ── 内部运维管理 API：全网 AI 爬虫聚合总控、服务器资产与站点路由管理 ──
            Route::middleware(['api.scope:crawler-monitor:manage'])
                ->prefix('crawler-monitor/admin')
                ->name('api.v1.crawler-monitor.admin.')
                ->group(function (): void {
                    Route::get('overview', [CrawlerMonitorApiController::class, 'adminOverview'])->name('overview');
                    Route::get('unmatched-hosts', [CrawlerMonitorApiController::class, 'adminUnmatchedHosts'])->name('unmatched-hosts');
                    Route::get('servers', [CrawlerMonitorApiController::class, 'listServers'])->name('servers.index');
                    Route::post('servers', [CrawlerMonitorApiController::class, 'storeServer'])->name('servers.store');
                    Route::patch('servers/{serverId}', [CrawlerMonitorApiController::class, 'updateServer'])
                        ->whereNumber('serverId')
                        ->name('servers.update');
                    Route::post('servers/{serverId}/rotate-token', [CrawlerMonitorApiController::class, 'rotateServerToken'])
                        ->whereNumber('serverId')
                        ->name('servers.rotate-token');
                    Route::get('servers/{serverId}/deployment-bundle', [CrawlerMonitorApiController::class, 'serverDeploymentBundle'])
                        ->whereNumber('serverId')
                        ->name('servers.deployment-bundle');
                    Route::get('sites', [CrawlerMonitorApiController::class, 'listSites'])->name('sites.index');
                    Route::post('sites', [CrawlerMonitorApiController::class, 'storeSite'])->name('sites.store');
                    Route::patch('sites/{monitoredSiteId}', [CrawlerMonitorApiController::class, 'updateSite'])
                        ->whereNumber('monitoredSiteId')
                        ->name('sites.update');
                    Route::delete('sites/{monitoredSiteId}', [CrawlerMonitorApiController::class, 'destroySite'])
                        ->whereNumber('monitoredSiteId')
                        ->name('sites.destroy');
                });
        });
    });
