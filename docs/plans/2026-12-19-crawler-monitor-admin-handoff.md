# 爬虫监管后台页 · 接手文档（2026-12-19）

读者假设：**完全没有本轮会话上下文**。读完本文件即可开工，不需要再读其他会话记录。
任务性质：**开发**（不是审核）。做完 §9 的阶段 A 必须停下来汇报，不要一路做到底。

---

## 0. 一句话任务

全网 AI 爬虫遥测监管的**后端、数据、对外接口、客户机装机脚本已经全部做完并入库**，唯一缺的是**平台运营者自己的后台页面**——现在运营者要看全网汇总、签发/轮换上报凭证、登记被监管域名，只能拿 API Token 打 curl。请把这些补成 Blade 后台页。

---

## 1. 红线（不可让步）

仓库 `D:\wwwroot\GEOFlow`，分支 `dev-local`。这是上游 `yaojingang/GEOFlow` 的**私有**衍生版：

- **永不 push 到 `origin`**、永不对上游开 PR、永不 merge 上游 `main`。上游提交只用于往本地线 cherry-pick。
- 提交一律**逐文件 pathspec**（本仓是多会话共享工作树）：`git commit -F <msg> -- <path1> <path2>`，禁止 `git add -A` / `git add .` / 裸 `git commit`。提交后立即 `git show --stat HEAD` 核对文件数与预期一致。
- 提交前 `git diff --cached --name-only` 必须为空（非空说明别人已暂存，等对方提交完再动）。
- **push 到 `myfork` 需要单独授权**，一次授权只对一批有效，不沿用。用户没明说就不要推。
- 数据库写操作（迁移、补数据、清表）需要单独授权。**只读查询随便**。
- 新增文件优先，尽量把改动收在新增文件里，少动 `routes/web.php` 这类上游共享文件（见 §3 的范式）。

---

## 2. 现状与证据

### 2.1 后端已就绪（全部已提交，工作树干净）

| 能力 | 落点 | 核验方式 |
|---|---|---|
| 5 张表（服务器/被监管站点/原始明细/日聚合/日热词） | `database/migrations/2026_12_01_000001_create_crawler_telemetry_tables.php` | 本机已 `Ran`（batch 8），列数 20/15/15/10/14 |
| 上报接收入口 | `routes/api.php:46-48`（中间件 `api.recovery`、`crawler.ingest_auth`、`throttle:crawler-ingest`） | `php artisan route:list` 可见 |
| 租户只读接口 ×3 | `routes/api.php:286-293`，`api.tenant` + `api.scope:crawler-monitor:read` | 同上 |
| 运维总控接口 ×11 | `routes/api.php:296-321`，`api.scope:crawler-monitor:manage` | 同上 |
| 查询/聚合/装机配置服务 | `app/Services/GeoFlow/CrawlerMonitor/`（`CrawlerMonitorQueryService`、`CrawlerIngestService`、`CrawlerDeploymentTemplateService`、`DomainNormalizer`） | 见 §5 |
| 签发上报凭证的 CLI | `php artisan geoflow:crawler-server-create <server_code> <name> --env=linux_baota --ip=`（`app/Console/Commands/ProvisionCrawlerServerCommand.php:15-18`）；清理超期明细 `geoflow:prune-crawler-raw-events` | 签名实读 |
| 客户机一键装机脚本 | `deploy-scripts/crawler-agent/`（`README.md`、Linux 宝塔 `.sh`、Windows 宝塔 `.ps1`、`nginx/`、`vector/`、无常驻的 `push-daily-fallback.*`） | 目录实列 |
| 配置开关 | `config/geoflow.php:408-415`（队列名/保留天数/批量上限/载荷上限/限流/离线判定分钟）、`:144-148`（AI 爬虫分层放行）；副本数在 `config/horizon.php:278` | 行号实读 |
| Token 可选作用域目录 | `app/Services/Api/ApiTokenService.php:288` 已登记 `crawler-monitor:read` | 行号实读 |
| 已有测试 | `tests/Feature/CrawlerMonitor/CrawlerTelemetryIngestTest.php`、`CrawlerMonitorApiTenantIsolationTest.php`；`tests/Unit/AiBotClassifierTest.php` | 目录实列 |

### 2.2 后台页面=0（这就是缺口）

证据：`grep -rn crawler routes/web.php` **无任何命中**；`php artisan route:list` 里 `crawler` 只出现在 `api/v1/*` 与 `api/v1/crawler-telemetry/ingest`，**没有一条 `admin.*` 路由**。运营侧目前只能：CLI 签 token → curl 打 `api/v1/crawler-monitor/admin/*`。

---

## 3. 本仓后台开发范式（照着抄，别自创）

最新范式是 12-18 入库的「线下实体」模块，**独立路由文件 + 独立 ServiceProvider，不碰 `routes/web.php`**：

1. 路由文件 `routes/local_entity.php`：
   - `:17` 从 `config('geoflow.admin_base_path')` 取后台前缀（本机是 `geo_admin`），**不要写死**；
   - `:27` `Route::prefix($adminPrefix)->name('admin.')->middleware(['admin.locale'])`；
   - `:28-31` 再套 `['admin.auth','admin.activity','admin.recent']` + `->prefix(...)->name(...)->where(['entityId' => '[1-9][0-9]{0,17}'])`（**ID 参数一律带这个 where**，多个测试断言它，见 `tests/Feature/AdminAuthorImageLibraryStandalonePagesTest.php:363`）。
2. 挂载点 `app/Providers/LocalEntityServiceProvider.php:20`：`Route::middleware('web')->group(base_path('routes/<你的文件>.php'))`；在 `bootstrap/providers.php` 注册（现状见 `:5` 与 `:11`）。
3. 控制器：`app/Http/Controllers/Admin/LocalEntityAdminController.php`，返回视图时**必须带三件套**（`:75-77`）：`'pageTitle' => __('admin.<模块>.page_title')`、`'activeMenu' => '<侧栏 key>'`、`'adminSiteName' => AdminWeb::siteName()`（`app/Support/AdminWeb.php:24`）。
4. 视图：`@extends('admin.layouts.app')` + Tailwind 类 + lucide 图标 `<i data-lucide="plus">`，见 `resources/views/admin/local-entities/index.blade.php:1,20`。布局只有一份：`resources/views/admin/layouts/app.blade.php`。
5. 趋势图**用服务端内联 SVG，没有 Chart.js**：现成部件 `resources/views/admin/analytics/_line-chart.blade.php`（吃 `$series`/`$primaryKey`/`$secondaryKey`）、`_interactive-trend.blade.php`。`grep -rln "chart.js\|<canvas" resources/views/admin/` 为空。
6. 侧栏注册：`app/Support/AdminUiRegistry.php` 是唯一真相源，**三处都要写**：
   - `modules()`（`:19`）加一项：`key`/`group`/`label_key`/`icon`/`route`/`protected`/`patterns`/`recent_tone`（参照 `:53-56` 与 `:107-111`）。`protected => true` 表示仅超级管理员可见（`:353` 用 `canManageProtectedWorkflows()` 过滤，该方法等价 `isSuperAdmin()`，`app/Models/Admin.php:97-100`）。
   - `pageIdentities()`（`:162`）为**每一条后台页面路由**登记 `['key'=>..,'icon'=>..,'body_heading'=>'hidden'|'content']`（参照 `:234-237`）。列表/表单页用 `hidden`，详情页用 `content`。
   - 非页面的 JSON/下载/重定向路由要进 `routeClassification()`（`:447`）的 `endpoint`/`download`/`redirect` 名单（`:463` 起），否则全页冒烟测试会把它们当 shell 页去断言。
7. 文案：顶栏标题来自 `lang/<locale>/admin_pages.php`，键 = pageIdentity 的 `key`（`app/Support/AdminUiRegistry.php:343`）。页面正文文案放 `lang/<locale>/admin.php` 的模块块（参照 `lang/zh_CN/admin.php:7667`）。
8. **七语种**：`en / es / ja / pt_BR / ru / zh_CN / zh_TW`。**硬闸门**：`tests/Unit/AdminPtBrLocaleCoverageTest.php:12-22` 要求 `lang/en/admin.php` 的每一个叶子键在 `lang/pt_BR/admin.php` 里都存在，缺一个就红。其余语种不是闸门但属上游约定（跟版台账 §7 第 7 行已把「新模块硬编码中文」记成存量债务，别再扩大）。

---

## 4. 要做的页面

统一前缀建议 `crawler-monitor`，侧栏 `group => 'geo'`（与 GEO 诊断/品牌监测同一组）。

| 页 | 路由名 | 数据源 | 关键交互 | 权限 |
|---|---|---|---|---|
| P1 全网总览 | `admin.crawler-monitor.index` | `getGlobalOverview($range, ?$monitoredSiteId)` | 周期切换（`resolveDateRange` 支持 `period`/`date_from`/`date_to`）、按被监管站点筛选、四个分类占比、日趋势（复用 §3.5 的 SVG 部件）、bot 排行、热词表、未归属告警条 | 全员可读；写入操作另行 |
| P2 采集服务器 | `admin.crawler-monitor.servers.*` | `crawler_servers` 表 + 服务 | 新建（签发一次性明文 Token，**只在创建/轮换后当场展示一次，库里只有指纹**）、启停、**轮换 Token**、**装机配置生成**：调 `CrawlerDeploymentTemplateService::buildBundle()` 渲染可复制的宝塔 include 行、Linux/Windows 一键命令、Vector TOML、cron 降级命令；显示在线/离线（`CrawlerServer::isOnline()`）、`last_seen_at`、累计入库数 | 建议 `admin.super` |
| P3 被监管站点 | `admin.crawler-monitor.sites.*` | `crawler_monitored_sites` | 新增/编辑/暂停/删除：客户名、主域名、别名域名（≤32 条）、是否剥查询串、备注；域名校验复用 `DomainNormalizer::normalizeSiteDomain()`（拒绝裸 IP / localhost） | 建议 `admin.super` |
| P4 未归属域名 | `admin.crawler-monitor.unmatched` | `getUnmatchedHosts($range, $limit)` | 隔离桶列表（host + 命中数 + 最近时间），**一键「登记为被监管站点」**预填 P3 表单——这是运营闭环最容易断的地方，别省 | 建议 `admin.super` |
| P5 站点详情钻取（可选） | `admin.crawler-monitor.sites.show` | `getTenantOverview/getTenantBots/getTenantTopUrls` 的同类查询，或按 `monitored_site_id` 走 `getGlobalOverview($range, $id)` | 单站趋势 + bot 明细 + 热词 + 原始明细采样 | 全员可读 |

**不要**新写一套聚合 SQL。日聚合、分类桶、`is_unmatched` 隔离语义都已在 `CrawlerMonitorQueryService` 里，直接注入调用；页面需要新查询时优先给服务加方法，控制器只做参数与视图装配。

**注意数据为空是常态**：新装后台一条数据都没有，P1/P4 必须渲染成「暂无上报」而不是崩或空指针（全页冒烟测试用 `UiV3ReviewSeeder`，里面**没有**爬虫夹具，见 §6）。

---

## 5. 数据契约（实读，可直接依赖）

`CrawlerMonitorQueryService` 公开方法（`app/Services/GeoFlow/CrawlerMonitor/CrawlerMonitorQueryService.php`）：

- `:26 resolveDateRange(?string $period, ?string $dateFrom, ?string $dateTo): array` → `['period','date_from','date_to','days']`
- `:82 resolveTenantMonitoredSites(int $tenantSiteId, ?int $requestedMonitoredSiteId): array`
- `:122 getTenantOverview` / `:142 getTenantBots` / `:159 getTenantTopUrls`
- `:181 getGlobalOverview(array $range, ?int $monitoredSiteId): array` → 顶层键 `range`、`fleet`（`servers_total`/`servers_online`/`servers_active`/`monitored_sites_total`/`unmatched_hits`/`unmatched_hosts_count`）、`summary`、`categories`、`daily_trend`、`bots`、`top_urls`
- `:230 getUnmatchedHosts(array $range, int $limit = 50): array`（limit 夹在 1..200）

`summary` 的键（同类构造在 `buildOverviewForMonitoredSites`）：`total_requests`、`live_rag_requests`、`search_index_requests`、`training_requests`、`scraper_tool_requests`、`total_bytes`、`avg_request_time_ms`、`error_rate_percent`、`robots_txt_hits`、`unique_bots`；`categories[]` 为 `['category','request_count','share_percent']`。

分类常量：`app/Support/Analytics/AiBotClassifier.php:15-33` → `training`、`search_index`、`live_rag_fetch`、`scraper_tool`、`mixed`、`other_ai`。

服务器模型：`app/Models/CrawlerServer.php` → `STATUS_ACTIVE`/`STATUS_DISABLED`（`:16-18`）、`ENVIRONMENTS`（`:20`，`linux_baota|windows_baota|cron_fallback|custom`，见 CLI 描述）、`isOnline(?int $staleMinutes)`（`:87`）、`generateIngestToken(): array{plain_token,token_hash,token_prefix}`（`:66`，前缀取明文前 12 字符）。

装机包：`CrawlerDeploymentTemplateService::buildBundle(CrawlerServer $server, ?string $plainToken, ?string $baseUrl): array`（`:17`）→ 键含 `server_code`、`environment`、`ingest_endpoint`、`token_hint`、`nginx_include_snippet`、`windows_nginx_include_snippet`、`linux_baota_command`、`windows_baota_command`、`vector_linux_toml`、`vector_windows_toml`、`cron_fallback_command`。**明文 Token 只在创建/轮换的那一次响应里出现**，之后 `token_hint` 退化为 `前缀***`——页面上要如实写成「需轮换才能再拿明文」，不要伪装成可回看。

表列（本机 `Schema::getColumnListing` 实取）：

- `crawler_servers`: `server_code, name, environment, ip_hint, ingest_token_hash, token_prefix, status, last_seen_at, last_batch_events, total_events_ingested, notes`
- `crawler_monitored_sites`: `site_id(nullable), customer_name, primary_domain(unique), domain_aliases(json), strip_query_params, status, notes`（迁移 `:31-34`）
- `crawler_events_raw`: `server_id, monitored_site_id(nullable), event_at, stat_date, host, server_name, ip, bot_name, bot_category, method, path_clean, path_hash, status_code, bytes_sent, request_time_ms, user_agent, ua_hash, is_unmatched`
- `crawler_daily_stats`: `monitored_site_id, stat_date, bot_name, bot_category, request_count, bytes_sent_total, request_time_ms_total, status_2xx..5xx_count, robots_txt_hits`
- `crawler_daily_top_urls`: `monitored_site_id, stat_date, path_hash, path_clean, request_count, live_rag_count, search_index_count, training_count, bytes_sent_total, error_count, last_bot_name, last_seen_at`

对外接口的字段校验规则可以直接搬到后台表单：`app/Http/Controllers/Api/V1/CrawlerMonitorApiController.php` 的 `storeServer`（`:148`）、`storeSite`（`:278`）——`server_code` 正则 `/^[a-z0-9][a-z0-9._-]*$/i` 且唯一、`name` ≤120、`notes` ≤2000、`domain_aliases` 数组 ≤32 项。

**凭证卫生红线**：`ingest_token_hash` 是唯一入库形态，任何页面、日志、导出、flash 消息都不得落明文；不要把明文塞进 `session()` 或 URL query。

---

## 6. 硬验收判据（写成能证伪的）

按顺序做，每条要贴**原始判定行**，不接受「应该没问题」：

1. `php artisan route:list` 里出现全部 `admin.crawler-monitor.*`，且每条 GET 页面路由都能在 `AdminUiRegistry::pageIdentities()` 找到条目；POST/JSON 端点都在 `routeClassification()` 名单里。
2. **全页冒烟**：`tests/Feature/AdminUiV3FullPageSmokeTest.php` 的 `test_every_v3_shell_page_renders_with_review_fixtures` 里 `:101` 是**写死的条数断言**，加了页面必须同步改这个数。改完必须绿，且新页面自动满足 `:110-112`（HTTP 200、含 `data-gf-shell`、含 `data-admin-product-footer`）与 `:123-127`（`main#main-content` 内**恰好一个 `<h1>`**、恰好一个 `data-gf-topbar-identity`、顶栏图标与 `pageIdentity.icon` 一致、`data-gf-page-heading` 值与 `body_heading` 一致）。要真正绿，得先把 §7 那条存量红一起解掉（它挡在计数断言上），并在交付说明里写清「149→N 的变化由谁贡献」。
3. 新增 Feature 测试（参照 `tests/Feature/AdminLocalEntityTest.php` 的写法）至少覆盖：① 空库渲染不崩；② 非超级管理员看不到/打不开写入页与写入路由；③ 创建服务器后页面/响应只出现 `token_prefix`，**明文不落库不落日志**（断言 `crawler_servers.ingest_token_hash` 非明文且 `str_contains(响应内容, 明文) === false`）；④ 轮换后旧 token 立刻失效（走真实上报接口打一次，断 401/403）；⑤ P4 的一键登记会把未归属 host 预填进 P3 表单并成功创建站点。
4. `tests/Unit/AdminPtBrLocaleCoverageTest.php` 必须绿（新增 en 键同批补 pt_BR）。
5. `tests/Feature/AdminUiV3RouteRegistryTest.php` 必须绿。若参照 `:50-83` 给新模块加「每个角色都有侧栏入口」断言，注意 `protected => true` 的模块**只**对超级管理员出现，断言要按实际角色写。
6. 七语种：`admin_pages.php` 的每个新 key、`admin.php` 的每个新模块键，7 份文件都要有；`grep -c` 自证每份命中数一致。
7. 独立性证明（本次交付的目的本身）：运营者**不开终端、不拿 API Token**，纯点后台就能完成「登记客户机 → 拿到明文 Token 与装机命令 → 登记域名 → 看到该站点的日聚合与未归属桶」全链路。请在 README 或交付说明里用一段真实操作记录证明（含截图或请求日志）。

---

## 7. 已知干扰项（**不是你弄坏的，也别顺手修**）

- `AdminUiV3FullPageSmokeTest` 在当前 HEAD 上**本来就是红的**：`Failed asserting that actual size 153 matches expected size 149`（`tests/Feature/AdminUiV3FullPageSmokeTest.php:101`）。根因已定位：`149` 是我在 `4e91a67a` 写的，之后 `02cfa5af`（线下实体模块）新增了 `admin.local-entities.index/create/edit/show` 四条 shell 页没同步计数；已用 `git merge-base --is-ancestor 4e91a67a 02cfa5af` 证序。你只需要在动这条断言时知道起点是 153。
- `AdminDistributionPageTest` 存量 `Tests: 96, Assertions: 961, Errors: 1, Failures: 1`——两条用例挂在导出包 `php -S` 子进程返回 404（`tests/Feature/AdminDistributionPageTest.php:3206`、`:3326`）。三段 A/B 已证与本批无关，按已知基线处理。
- 本机有两个 PHP CLI，**各自只能跑绿一半**：PATH 上 8.2.20 有 sqlite 但 `disable_functions` 禁 `symlink`；`D:/BtSoft/php/83/php`（8.3.36，与生产一致）没开 `pdo_sqlite`/`sqlite3`。跑 Feature 用后者时必须带 `-d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=1024M`。同一用例可能 8.2 绿 8.3 红，涉及并发/锁的结论要两个都跑。
- **跑测试前先** `php artisan config:clear && php artisan route:clear`，否则缓存里写死 `env=production`，`RefreshDatabase` 会弹交互确认并伪装成 Mockery 报错。`phpunit.xml` 已 pin `APP_URL`，别改回去。
- Feature 批**必须串行**：`Storage::fake('local')` 的假盘落在仓库共享路径，两个 phpunit 并发会互相删文件，出假红。
- 本机数据库：项目 `.env` 指 `pgsql 127.0.0.1:25433 / geo_flow`，实例是 `D:\pgsql17`（默认**不开机自启**，连不上先跑 `D:\pgsql17\pg-start.bat`）。5432 上是另一个站点的宝塔 pgsql16，**不是本项目的库**。
- `2026_12_18_090000_create_local_entities_table` 在本机仍 **Pending**：线下实体的侧栏入口和页面已入库，但表没建，本地打开那几页会报缺表。这是别人的模块，**不要替用户决定补跑**，撞见就按环境缺失记录。
- 工作树是共享的：动手前 `git status --porcelain`，若有别人的未提交件，逐文件 pathspec，别把别人卷进来。

---

## 8. 待拍板（**列出来问用户，不要自己定**）

- **D1 写权限收多严**：建议采集服务器/被监管站点/未归属登记三类写入页统一挂 `admin.super`（现成写法见 `routes/web.php:195-216`），侧栏项 `protected => true`。代价：普通管理员完全看不到这三类入口。备选：普通管理员可读列表、仅超管可写。
- **D2 装机产物怎么给**：(a) 页面内渲染文本 + 复制按钮（零新资产，推荐）；(b) 打包 zip 走 `download` 分类。选 (b) 需要在 `routeClassification()` 的 `download` 名单登记，且要处理明文 Token 落文件的风险。
- **D3 前端取数方式**：服务端 Blade 直调服务（与全仓现状一致、能被冒烟测试覆盖，推荐）vs 页面 JS fetch 现有 `api/v1/crawler-monitor/admin/*`（省服务端代码，但脱离 `admin.auth` 会话体系，需要额外发前端 token，且全页冒烟测不到内容）。
- **D4 客户自助页要不要做**：目前后台 `admins` 表**没有站点归属维度**（列清单实取，无 `site_id`），多租户隔离只在 API Token 层。所以「客户登录后台看自己站点」这条在本仓做不到干净——建议本期只做运营者视图，客户侧继续走只读 API。是否接受？
- **D5 周期选择器**：`resolveDateRange` 只吃 `period`/`date_from`/`date_to`。是沿用现成 period 档位，还是加自由区间 + 快捷项？
- **D6 是否给 P1 加导出**（CSV）：现成 `download` 分类先例是 `admin.link-pool.dashboard.csv`。默认不做，除非用户要。

---

## 9. 开工顺序

- **阶段 A（做完就停下来汇报，等确认）**：只搭骨架——新路由文件 + ServiceProvider + 注册、`AdminUiRegistry` 三处登记、`admin.php`/`admin_pages.php` 的 zh_CN+en+pt_BR 文案、P1 与 P4 两个只读页（空库能渲染）。跑 §6 的 2/4/5/6 并把判定行贴出来。
- **阶段 B**：P2/P3 写入页 + Token 一次性展示 + 轮换 + 装机包渲染，补 §6 的 3①–④ 测试。
- **阶段 C**：P4 一键登记闭环 + §6 的 3⑤、§6 的 7 全链路自证，更新 `docs/CHANGELOG.md` 与 `docs/CHANGELOG_en.md`、跟版台账 `docs/fork-feature-diff-and-upstream-merge-plan.md`（§3 能力表补一行「后台页面已交付」，§7 存量表把 153≠149 与新增计数一并记清）。
- 每阶段收口都按 §1 的 pathspec 方式提交；**push 前要单独问用户**。

---

## 10. 本机可用的探针命令

```bash
cd /d/wwwroot/GEOFlow
php artisan config:clear && php artisan route:clear          # 跑测试前必做
php artisan route:list --path=crawler                        # 现有 15 条对外路由 + 你新增的后台路由
php -r '$r=json_decode(shell_exec("php artisan route:list --json 2>/dev/null"),true);
foreach($r as $x){ if(str_starts_with((string)$x["name"],"admin.crawler")) printf("%-8s %-56s [%s]\n",$x["method"],$x["uri"],implode(",",(array)$x["middleware"])); }'

php artisan migrate:status | tail -5                          # 只读，确认自己的库状态
D:/BtSoft/php/83/php -d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=1024M \
  vendor/phpunit/phpunit/phpunit --filter <用例名> tests/Feature/<你的测试>.php --no-coverage

# 全页冒烟（慢，渲染上百页；后台串行跑）
D:/BtSoft/php/83/php -d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=1024M \
  vendor/phpunit/phpunit/phpunit --filter test_every_v3_shell_page_renders_with_review_fixtures \
  tests/Feature/AdminUiV3FullPageSmokeTest.php --no-coverage

# 台账重跑（改了后台路由就要跑，否则对外文档过期）
php scripts/export-management-coverage.php && php scripts/export-management-coverage.php --check   # 期望 rc=0
```

后台访问（本机）：`http://<站点>/geo_admin`，前缀来自 `config('geoflow.admin_base_path')`。**不要**为了截图去改 `.env` 或动生产。
