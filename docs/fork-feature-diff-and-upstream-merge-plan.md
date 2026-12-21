# GEOFlow 二开特性对照与上游跟版建议（不回流）

> 取证时间：2026-12-09。取证基线：本地分支 `dev-local` HEAD `85d5745`，上游 `origin/main` HEAD `c6be545`，共同祖先 `25e42f0`（2026-10-26）。
> 本文所有数字、文件与行号均为当次命令实测，非估算；执行合并前请按 §6 的配方重新测量。

## 1. 结论速览

- **“合并上游”的方向只有一个：把上游改动拉进这份私有二开线**。维护者已确认**不向原版提 PR、不做功能回流**；`yaojingang/GEOFlow` 是开源上游，只作为修复与新特性的来源。你自己的 `myfork` = `syj54p/GEOFlow` 是 `dev-local` 的备份远端，也不存在“合并 fork”。历史上对外只提交过 **1 个 PR（#180，2026-11-26 开、2026-12-02 被上游关闭未合并）**，它是旧「提交」条款的产物，取证与遗留分支见 §2 末节。
- ✅ 规则冲突已消除（2026-12-10 改写）：`AGENTS.md` 与 `docs/agent-config/AGENTS.md` 原先要求「推 `codex/` 功能分支 → 对上游 `main` 开 PR → 检查通过后合并」，现已改为「只提交到本地 `dev-local`；`origin` 仅只读 fetch 跟版；禁止向 `origin` 推送、禁止在上游开 PR；推送 `myfork` 备份需单独授权」，并写入了 pathspec 提交纪律与并行会话保护。跟版若带回上游对该文件的修改，保留私有版口径。
- 分叉规模：**落后上游 13 个提交，本地领先 24 个提交**；差异 **219 个文件，+31,716 / −1,316**，其中 **22 个 fork 独有的数据库迁移**。
- 真正的合并风险不是文本冲突，而是**两套并行落地的租户/权限层**：上游 #184 + #182 引入 projects / 城市分站 / 四级角色 RBAC / `project_scope_mode` 项目级隔离（`ProjectContextResolver`、`ProjectScopedQueryService`）；fork 引入 `personal_access_tokens.site_id` + `api.tenant` → `ResolveTenant` 中间件（[bootstrap/app.php:98](file:///D:/wwwroot/GEOFlow/bootstrap/app.php#L98)）+ 知识库 K1–K7 隔离。注意 `ResolveCurrentSite` **在共同祖先 `25e42f0` 就已存在**，是双方共用的基线，不是上游新加的对立物。
- 冲突面可控：**双方都改过的文件只有 31 个**（fork 改 219，上游改 350），其余是可自动合入的新增文件。逐个提交的重叠度差异很大：#184 撞 22 个文件，而 #170/#165/#175/#176 **各撞 0 个**（见 §6 路线 A）。
- fork HEAD 上已有 **3 个上游一致性闸门是红的**（见 §7），合并前要先清障，否则冲突和存量故障会混在一起无法归因。

## 2. 仓库与版本事实

| 项 | 值 | 取证命令 |
| --- | --- | --- |
| 上游远端 | `origin` → https://github.com/yaojingang/GEOFlow.git | `git remote -v` |
| 备份远端 | `myfork` → https://github.com/syj54p/GEOFlow.git | `git remote -v` |
| 本地分支 | `dev-local` @ `c8605c2`（本文档写作时；起点基线为 `85d5745`，2026-11-09） | `git log --oneline -1` |
| 上游分支 | `origin/main` @ `c6be545`（2026-12-02） | `git log --oneline -1 origin/main` |
| 落后 / 领先 | 13 / 24（本文写作时已推进到 13 / 37） | `git rev-list --left-right --count origin/main...dev-local` |
| 差异 | 219 files, +31,716 / −1,316 | `git diff --shortstat $(git merge-base …) dev-local` |
| fork 独有迁移 | 22 个 | `git diff --diff-filter=A -- database/migrations` |
| 版本号 | fork `version.json` = **3.2.0-beta.2**；上游 = **3.2.1** | `git show <ref>:version.json` |
| 本地 `v3.2.1` 标签 | 指向**上游提交** `4bac61b`，不是 fork 自己的发布点 | `git tag -v v3.2.1` |

> 版本号这条要单独注意：fork 的 `version.json` 还停在 3.2.0-beta.2，而上游 `4bac61b` 已“准备 3.2.1 生产安装与升级”。站点自带更新中心会读 `version.json`/归档 URL，**不跟版就等于把上游的安装/升级修复挡在门外**。

### 浅克隆已修正 + 上游 62 个 `codex/*` 分支的完整取证（2026-12-10）

**背景**：本仓原先是 **single-branch 浅克隆**（`remote.origin.fetch` 只有 `+refs/heads/main:refs/remotes/origin/main`，`.git/shallow` = `25e42f0`，日期 2026-10-31），所以 `origin/main` 只看得到 14 个提交、且对多数分支 `git merge-base` 返回空。`D:\wwwroot\GEOFlow-qr-commit` 也不是独立克隆，而是 `gitdir: D:/wwwroot/GEOFlow/.git/worktrees/GEOFlow-qr-commit` 的**链接工作树**，与主仓共用同一对象库和同一份 shallow 文件 ⇒ 本机此前不存在完整历史。

维护者授权后执行 `git fetch --unshallow origin '+refs/heads/*:refs/remotes/origin/*'`（只读远端，未推送）：

| 核验项 | 修正前 | 修正后 |
| --- | --- | --- |
| `origin/main` 历史深度 | 14 | **443**（tip 仍是 `c6be545`，2026-12-02） |
| `25e42f0` 是否有父提交 | 无（浅边界假象） | 有（`f3aab854`） |
| 真实 merge-base | `25e42f0` | **仍是 `25e42f0`（2026-10-26）** ⇒ 分叉点是真的，§4/§5 的“落后 13”“31 个双改文件”口径成立 |
| 落后 / 领先 | 13 / 24 | 13 / **37**（含本次跟版与文档提交） |
| 与 main 无共同祖先的分支 | 55 / 62 | **0 / 62** |
| `dev-local` 完整深度 | 38 | **468** |

**62 个分支的三重取证**：

1. **tip 日期筛选** —— 只有 **7 个**分支的 tip 晚于分叉点：`release-3.2.1-readme`(11-08)、`local-updates-20261101`(11-01)、`release-3.2.1-20261110`(11-10)、`glm-output-diagnostics`(11-13)、`theme-major-compatibility`(11-08)、`fix-long-thinking-timeouts`(11-13)、`admin-controls-version-notices`(11-12)。其余 55 个 tip 都早于 2026-10-26，是 squash 合并后未删除的历史 PR 快照（如 `topics-and-theme-library` 423 提交 / tip 10-01、`admin-ai-config-sharing` tip 09-03）。
2. **新增文件存在性（决定性判据）** —— 把 62 个分支相对各自主干 merge-base **新增的每个文件**逐个在 `origin/main` 里核对，**缺失总数 = 0**，即上游没有任何绕过 `main` 落地的文件。注意取证命令必须用 `git ls-tree --name-only origin/main -- "$path"`；`git cat-file -e origin/main:"$path"` 会被 MSYS 把 `:` 与 `/` 改写成反斜杠路径，从而**批量假报缺失**（本文初版就是这样误判出“7 个 CLI workflow 未并入”，实际 `origin/main` 与 fork 的 `ca125601 (#145)` 都有）。
3. **祖先与 patch-id** —— 20 个分支 tip 已是 `origin/main` 的祖先（直接进主干），42 个不是（squash 合并后 tip 永不成为祖先），与判据 2 一致。7 个晚于分叉点的分支已用 patch-id/树比对确认对应关系：`00d0f2c0` ≡ main `8b32e2c`(**#173**)、`7417a744` ≡ `970d42a`(**#170**)、`55927b7d` ≡ `6976eec`(**#176**)、`1f6ede32` 与 `bb8bde2`(**#168**) 树完全一致。

**结论：不需要再“把原版新增的拉下来比对合并”。** 上游所有功能代码只经 `main` 落地，而 `main` 领先我们的 13 个提交已逐条处理完（9 摘 —— 含 1 笔部分摘取 —— / 4 挂，见 §6 执行结果）；`codex/*` 分支里没有第 14 项。剩下的待定项仍然只是 §6 那 4 个挂起提交（#184/#182/#166/#178），且它们挂起的原因全是「撞并行会话的未提交文件」或「需要 DDL 授权」，不是没有价值。

### 上游侧唯一一次对外提交：PR #180（已关闭未合并）与遗留分支/工作树（2026-12-10 取证）

**为什么要单独记一节**：本仓改写「提交」条款之前，任何会话听到「提交」都会按旧规则去上游开 PR —— 已经产生过一次真实后果。以后任何会话**不得再向 `yaojingang/GEOFlow` 开 PR、提 issue 或留言**；本节是这件事的唯一事实记录，避免重复取证或误以为“我们还欠上游一个 PR”。

**时间线**（UTC 与北京时间并列，均取自 GitHub API）：

| 时间 | 事件 | 证据 |
| --- | --- | --- |
| 2026-11-09 | fork 在自己的 `a081fbb3`（P0/P1/P2 全量交付）里删掉侧栏二维码入口与社群弹窗 | `git log -S'data-dialog-open="qr"' dev-local -- resources/views/components/admin/v3/sidebar.blade.php` |
| 2026-11-26 00:40 (11-25 16:40Z) | 在链接工作树 `D:/wwwroot/GEOFlow-qr-commit` 的 `codex/remove-admin-qr-entry` 分支上做出提交 `ef60a4d3`，作者署名 `shendff` | `gh api repos/yaojingang/GEOFlow/pulls/180/commits` |
| 2026-11-26 00:43 (11-25 16:43Z) | **PR #180** 创建：head `syj54p:codex/remove-admin-qr-entry` → base `yaojingang/GEOFlow:main`；1 提交、2 文件、+0/−47 | `gh api repos/yaojingang/GEOFlow/pulls/180` |
| 2026-12-02 15:32 (07:32Z) | **`yaojingang` 关闭，未合并**（`merged_at = null`），并 @ 了 `syj54p` | `gh api repos/yaojingang/GEOFlow/issues/180/events` |

上游关闭理由原文：「侧栏社区二维码与项目链接属于 GEOFlow 官方默认入口，且受 `AdminUiV3ShellTest` 覆盖，上游暂不移除；如有白标或隐藏需求，建议在自有部署分支中定制。」—— 即**上游明确把这类改动推回给私有分支**，与 §1 的口径一致。

改动内容只有两个 Blade：`resources/views/components/admin/v3/sidebar.blade.php`（−1 行按钮）与 `resources/views/components/admin/v3/dialogs.blade.php`（−46 行弹窗）。

**除此之外，对上游的提交是零**（2026-12-10 逐项核验，命令可复跑）：

| 核验项 | 命令 | 结果 |
| --- | --- | --- |
| 我开的 PR | `gh api -X GET search/issues -f q='repo:yaojingang/GEOFlow author:syj54p type:pr'` | **1**（只有 #180） |
| 我开的 issue | 同上 `type:issue` | **0** |
| 我写过的评论 | `... -f q='repo:yaojingang/GEOFlow commenter:syj54p'` | **0** |
| 我写过的 review 行评论 | `gh api 'repos/yaojingang/GEOFlow/pulls/comments?per_page=100'` 过滤 `user.login=="syj54p"` | **0** |
| 上游 64 个 ref 里有没有我署名的分支 | `git for-each-ref --format='%(authoremail)' refs/remotes/origin` 去重计数 | **0**（64 个的 author email 全是 `kingboke@gmail.com`，即维护者本人的 agent 分支） |
| 是否有第二个身份 | `author:shendff` 搜索 | GitHub 返回 422「用户不存在」⇒ 只有 `syj54p` 一个账号 |

**当前实际状态**：

- fork 的 `dev-local` 仍然**没有**二维码入口（`data-dialog-open="qr"` 与 `gf-community-dialog` 命中数均为 0），上游 `origin/main` 仍有（命中 1）⇒ 定制没丢，也不需要回流。
- `ef60a4d3` **不是** `dev-local` 的祖先（`git merge-base --is-ancestor ef60a4d3 dev-local` 返回非 0），它只活在 `codex/remove-admin-qr-entry` 上。
- 上游那句“受 `AdminUiV3ShellTest` 覆盖”是真的：`git show origin/main:tests/Feature/AdminUiV3ShellTest.php` 的 375–379 行断言 `data-dialog-open="qr"`、`data-gf-modal="qr"`、`admin.ui_v3.qr_title` 等必须存在。**⇒ 将来若走路线 B 全量合并，这个闸门会把二维码按钮和弹窗一起要回来**，届时要么改 fork 侧测试、要么把二维码留在 fork 里，属新的决策点（并入 §9#9 的权威模型讨论面）。

**遗留物清单**（都无危害，但会让下个会话误判“还有未并入的上游工作”，清理属破坏性操作、需单独授权，见 §9#11）：

| 遗留 | 实况 | 判定 |
| --- | --- | --- |
| 链接工作树 `D:/wwwroot/GEOFlow-qr-commit` | `git worktree list` 命中，签出 `codex/remove-admin-qr-entry` @ `ef60a4d3`，gitdir 指向主仓 `.git/worktrees/GEOFlow-qr-commit` | 纯 PR 载体，内容已被 fork 侧 `a081fbb3` 覆盖 |
| 本地分支 `codex/remove-admin-qr-entry` | `ef60a4d3`，跟踪 `myfork/codex/remove-admin-qr-entry` | 同上 |
| `myfork` 上的 `codex/remove-admin-qr-entry` | `gh api repos/syj54p/GEOFlow/branches` → `ef60a4d3` | PR 源分支，PR 已关闭，GitHub 侧可删 |
| `myfork` 上的 `main` | `bb8bde27`（上游 #168，是 `origin/main` 的祖先），本地**不跟踪**（无 `refs/remotes/myfork/main`） | 陈旧镜像，无 fork 独有内容 |
| 本地分支 `main` | `1097c1e6`，`ahead 3 / behind 13`；那 3 个提交（`1097c1e6`/`1e496b93`/`17395ee3`）**已全部是 `dev-local` 的祖先** | 陈旧指针，不是孤儿工作 |

> 顺带纠正本文初版口径：`myfork` 上不是 2 个分支而是 **3 个**（`dev-local` + `codex/remove-admin-qr-entry` + `main`）；`refs/remotes/myfork/dev-local` 的 reflog 有 6 条 `update by push`，说明备份推送由多个并行会话分别执行过，不是单次动作。

## 3. 二开新增特性（fork 独有，上游没有对应实现）

| 特性模块 | 后台入口 | 关键代码 | 独有迁移 |
| --- | --- | --- | --- |
| GEO 诊断（四维度评分 + 建议引擎） | 数据中心 → GEO 诊断 | `app/Services/GeoFlow/GeoDiagnosis/GeoDiagnosisOrchestrator.php`、`GeoDiagnosisScorer.php`、`GeoDiagnosisRecommendationEngine.php`、`AuthorityScorer.php`；诊断项 `app/Services/GeoFlow/GeoDiagnosis/Checkers/`（16 个 Checker，共同祖先里该目录为空 ⇒ 全部是 fork 新增，`ContentSamenessDiagnosisChecker.php` 于 2026-12-19 随批次一入库） | `2026_11_02_000001_create_geo_diagnosis_runs_table`、`_000002_create_geo_diagnosis_settings_table`、`2026_11_02_000002_add_site_id_to_geo_diagnosis_runs_table`、`2026_11_09_000001_add_authority_scores_to_geo_diagnosis_runs_table` |
| 品牌监测（AI 平台可见性/引用/情感） | GEO 组 → 品牌监测 | `app/Services/GeoFlow/BrandMonitor/`（Orchestrator、Visibility/Source/Sentiment、KeywordManager、ActivityLogger）+ `PlatformAdapters/`（ChatGPT / 豆包 / Google AI / Kimi / 通义 / 文心 共 6 个适配器 + Base + Interface）；`app/Http/Controllers/Admin/BrandMonitorController.php` | `2026_11_02_000003…_000007`（brand_platforms / brand_keywords / brand_monitor_results / brand_competitors / brand_activity_log） |
| GEOInflow 闭环 + 文章级诊断 | GEO 组 → GEO 闭环 | `app/Services/GeoFlow/GeoInflowOrchestrator.php`、`app/Jobs/*`（RunGeoDiagnosisJob / RunBrandMonitorJob / CleanupOldDiagnosisJob）、`app/Console/Commands/GeoInflowBatchEvaluateCommand.php`、`app/Http/Controllers/Admin/ArticleDiagnosisController.php`、`resources/js/admin/geo-inflow.js` | `2026_11_01_165425_create_geo_inflow_actions_table` |
| GEO 三级改写 + Schema.org + 内容工厂 7 阶段 | 任务/文章 | `app/Services/GeoFlow/ArticleGeoRewriteTierResolver.php`、`app/Services/GeoFlow/SchemaOrgJsonLdGenerator.php`、`app/Services/GeoFlow/ContentFactoryOrchestrator.php`、`app/Support/GeoFlow/ContentFactoryStage.php`、`app/Http/Controllers/Admin/ContentFactoryController.php` | `2026_11_01_133120_add_schema_org_and_factory_stage_to_articles` |
| 关键词 AI 拓展 | 素材 → 关键词库 | `app/Services/GeoFlow/KeywordExpansion/KeywordExpansionService.php`、`resources/views/admin/keyword-libraries/`（expand-preview） | `2026_11_09_100000_add_keyword_scoring_fields` |
| 内容模板（本次补侧栏） | **素材 → 内容模板**（本次新增入口；原先只有路由，后台点不到） | `app/Models/ContentTemplate.php`、`app/Services/GeoFlow/ContentTemplate/ContentTemplateService.php`、`app/Http/Controllers/Admin/ContentTemplateController.php`、`resources/views/admin/content-templates/`（4 个视图） | `2026_11_09_200000_create_content_templates_table` |
| 引用验证（本次补侧栏，折叠进 GEO 验证） | GEO 验证 → 详情页内 | `app/Models/CitationVerification.php`、`app/Services/GeoFlow/CitationVerification/CitationVerificationService.php`、`app/Http/Controllers/Admin/CitationVerificationController.php` | `2026_11_09_300000_create_citation_verifications_table` |
| GEO 验证报告（本次补侧栏） | GEO 组 → GEO 验证 | `app/Models/GeoVerificationReport.php`、`app/Services/GeoFlow/GeoVerificationReport/GeoVerificationReportService.php`、`app/Http/Controllers/Admin/GeoVerificationReportController.php` | `2026_11_09_400000_create_geo_verification_reports_table` |
| GEO 知识库（本次补侧栏） | GEO 组 → GEO 知识库 | `app/Models/GeoKnowledge.php`、`app/Services/GeoFlow/GeoKnowledge/GeoKnowledgeService.php`、`app/Http/Controllers/Admin/GeoKnowledgeController.php` | `2026_11_09_500000_create_geo_knowledge_base_table` |
| 提示词库批量导入 + 策略类提示词 | AI 配置器 | `1e496b9`（导入 yao-open-prompts 29 个模板）、`1097c1e`（`AiPromptController` 支持 strategy 类型）、`scripts/import-yao-prompts.php`、`app/Console/Commands/Provision…` 等 | `2026_11_01_100000_add_geo_rewrite_and_assessment_prompts`、`_125527_add_brand_knowledge_prompt`、`_132533_add_schema_org_geo_prompt` |
| Skill 集成（对外 API） | — | `app/Services/SkillIntegration/`（SkillManager / BaseSkill / GeoOptimizationSkill / QualityEvaluationSkill / SkillResult）、`app/Http/Controllers/Api/SkillController.php` | 无 |
| 线下实体主数据 + 站点表层投影（本次新增） | 内容组 → 线下实体（`admin.local-entities.*`） | `app/Models/LocalEntity{,Revision,Confirmation}.php`、`app/Services/LocalEntity/`（LocalEntityService / EntitySurfaceDigest / EntitySchemaProjector / EntityConsistencyAuditor / EntityAuditRunner）、`app/Support/LocalEntity/`、`app/Http/Controllers/Admin/LocalEntityAdminController.php`、`app/Http/Controllers/Site/LocationController.php`、`routes/local_entity.php`（由 `LocalEntityServiceProvider` 自行挂载，不经 `routes/web.php`）；文章 JSON-LD 收敛到 `app/Support/Site/ArticleSchemaPresenter.php`，26 个模板包的 `article.blade.php` 改为调用它 | `2026_12_18_090000_create_local_entities_table` |
| 多租户/知识库隔离（K1–K7、Phase 1–8） | 站点筛选选择器 | `ced37ed`/`26c1b24`/`9175d71`（`api.tenant` 中间件、检索链路 `visibleTo` 防线）、`700a543`（Admin 站点筛选）、`f3cdbde`（品牌监测数据错标修复） | `2026_11_07_000001_add_site_id_to_personal_access_tokens_table`、`2026_11_08_000001_add_site_id_to_knowledge_bases_table` |
| 全网 AI 爬虫遥测监管（后端 2026-12-19，后台 A/B/C 2026-12-21） | **后台页面已交付**：全网总览 / 采集服务器 / 被监管站点 / 未归属域名；超管一键登记、一次性凭证与装机文本，普通管理员只读，支持当前站点与日期日聚合 CSV。独立 `routes/crawler_monitor.php` + `CrawlerMonitorServiceProvider`，沿用 `AdminUiRegistry` 与七语种 | 接收网关 `app/Http/Controllers/Api/V1/CrawlerIngestController.php` + 独立鉴权 `app/Http/Middleware/AuthenticateCrawlerServer.php`（Token 只存 sha256，明文仅签发时展示一次）；异步入库与日级预聚合 `app/Services/GeoFlow/CrawlerMonitor/CrawlerIngestService.php`、`app/Support/Analytics/AiBotClassifier.php`、`DomainNormalizer.php`；租户只读与运维总控 `CrawlerMonitorApiController.php`/`CrawlerMonitorQueryService.php`（scope 分 `crawler-monitor:read` / `crawler-monitor:manage`）；装机与降级 `deploy-scripts/crawler-agent/`（Nginx 分流 + Vector 批量上报 / cron 降级）；清理 `geoflow:prune-crawler-raw-events`（默认留 14 天原始明细，日聚合不删） | `2026_12_01_000001_create_crawler_telemetry_tables`（5 张表）——**生产升级需跑迁移并为 Horizon 起 `crawler-ingest` 队列** |

另有 **GEO 批次一的其余面**（AI 爬虫分层 robots `RobotsPolicy`、llms 信噪比审计 `TG-01`、@graph 校验 `SchemaOrgChecker`、生成侧统一走 `SchemaGraphBuilder::normalizeToGraph`、诊断器注册 `ContentSamenessDiagnosisChecker`）已于 2026-12-19 全部入库；重复度检测本体 `app/Services/GeoFlow/ContentSamenessChecker.php` 同日稍早随「首段散文」修复入库（它此前一直是未跟踪文件，基座来自别的会话）。

两点跟版提醒：
- 本次模板包路径修复（`SiteThemePackageStorage::relativeFrom()` 同源分段 + 磁盘根 `path('')` 尾部反斜杠）属 fork 侧对上游 POSIX 假设的修正，上游代码按 POSIX 假设写分段，合并时**不要**让上游版本覆盖掉它，否则 Windows 上模板包会重新被判非法路径。
- 上游 `29a6c82` (#184) 的「城市分站」与本次「线下实体 / locations 前台页」是两套并行命名与路由域：`locations` 已加进 `ArticlePermalinkPattern` 的保留段，#184 若引入同名段或同名侧栏模块，合并时需要人工裁决命名，别指望自动合并。

> 验证口径补两条（2026-12-19 线下实体提交后复跑得出）：
> - **提交后要按「剥离别人未提交改动」的方式复跑闸门**：把提交动过的路径逐个还原到上一笔提交再跑，才算证明入库内容自洽。当天就抓到提交引用了只存在于别人工作区改动里的方法（前台 llms 输出调用 URL 生成器的新方法）——工作区里跑绿、纯 HEAD 树直接致命错误，当场补齐并入库。顺带两条踩坑：用 junction 把 `vendor/` 挂到别处做「隔离树」是**假隔离**，composer 的 `__DIR__` 会解析回真实仓库，被测代码仍是工作区版本，该法产出的结论全部作废；而把路径回退到基线再还原的操作会顺手吃掉自己**未提交**的文档改动，当天那份跟版提醒就是这么丢的。
> - **测试环境必须自己钉住站点基址**：`phpunit.xml` 原先只 pin 了 `APP_ENV/APP_KEY/DB_*`，漏了 `APP_URL`，于是 `config('app.url')` 退回开发者 `.env`（本机是 `http://geoflow.local`），把 18 个写死 `http://localhost` 的测试文件里规范链接/站点地图类断言拖红——**红在装机环境上，不在代码上**。现已补 pin；同时把本次新增测试里反向写死 `geoflow.local` 的三处（门店导航绝对链接、sameAs 的本站样本、托管站后台不落主站域名）改成从 `config('app.url')` 取值，换机器才既不会假红也不会假绿。

## 4. 上游新增（fork 缺失，13 个提交）

按合并优先级分组：

**A. 与 fork 的租户改造直接对撞（必须人工裁决）**
- `29a6c82` (#184, 2026-12-02) 城市分站 + 多项目管理 + 四级角色权限 + 任务仅生成草稿模式 —— **200 文件 / +16,504 / −1,167**。新增 `app/Http/Middleware/EnsureAdminPermission.php`（这个是 #184 独有的）与 `database/migrations/2026_12_02_*`（projects_tables / city_subsites_tables / project_id_to_core_business_tables / project_scope_mode_to_admins），并且**改了 `app/Support/AdminUiRegistry.php`**（新增 `projects`、`city_subsites`、`subsite-contents` 侧栏模块与 pageIdentities）。注意 `ResolveCurrentSite`、`EnforceCurrentSiteSurface`、`RecordSiteViewLog` 三个中间件**在共同祖先就有**，不是这次带来的新物，别把它们算进冲突面。**与 fork 重叠 22 个文件。**
- `c6be545` (#182, 2026-12-02) 四角色 RBAC 与项目级数据隔离安全加固 —— 改 `app/Models/Admin.php`、`app/Http/Middleware/AuthenticateApiToken.php`，新增 `tests/Feature/AdminProjectScopingTest.php`。**与 fork 重叠 2 个文件（见 §6 路线 A 的例外说明）。**
- `66d8c70` (#178, 2026-12-02) 质检调度 / 分类查询 / **共享 Blade 编译**修复 —— 与 fork 的文章质检、内容工厂管线相邻。**与 fork 重叠 3 个文件。**

**B. 版本与运维基线**
- `4bac61b` (#171) 准备 3.2.1 生产安装与升级（`version.json` 3.2.1）。
- `970d42a` (#170) 同步 3.2.1 正式版文档。
- `dc98f24` (#169) 3.x 模板兼容 + 安全补丁。
- `8b32e2c` (#173) 统一下拉控件间距、修复版本更新误报。

**C. AI 通道与采集**
- `6976eec` (#176) GLM Preview 思考预算与安全诊断。
- `173ef26` (#175) 正文请求超时提升到 600 秒。
- `afdbac9` (#165) 火山引擎官方多模态 embedding 契约。
- `147f932` (#167) 关键词采集成功标记与重采样。
- `df77389` (#166) 可固定、需显式开启的出站代理（egress proxies）。
- `bb8bde2` (#168) 分类筛选、托管主题访问与依赖安全更新。

## 5. 冲突面分析（双方都改过的 31 个文件）

复核命令（下表的 4 档刚好覆盖这 31 个文件，不多不少）：

```bash
BASE=$(git merge-base origin/main dev-local)
git diff --name-only $BASE dev-local | sort -u > /tmp/fork.txt
for c in $(git rev-list --no-merges $BASE..origin/main); do
  git show --pretty=format: --name-only $c | grep -v '^$'
done | sort -u > /tmp/up.txt
comm -12 /tmp/fork.txt /tmp/up.txt        # 应为 31 行
# 单提交重叠度（路线 A 的选择依据）
for c in $(git rev-list --no-merges $BASE..origin/main); do
  git show --pretty=format: --name-only $c | grep -v '^$' | sort -u > /tmp/c.txt
  echo "$(comm -12 /tmp/fork.txt /tmp/c.txt | wc -l) files  $(git log -1 --format='%h %s' $c)"
done | sort -n
```

| 档位 | 文件 | 处理方式 |
| --- | --- | --- |
| **硬冲突（同文件同函数）** | `app/Support/AdminUiRegistry.php`（上游加 projects/city-subsites，fork 加 geo/content_templates，且 fork 版还落后本次改动）；`routes/web.php`；`bootstrap/app.php`（中间件注册顺序）；`app/Models/Admin.php`（角色/权限方法）；`app/Models/Article.php`；`config/geoflow.php`；`composer.json`/`composer.lock` | 逐块人工裁决，保留双方新增，别用 `--ours/--theirs` 整文件覆盖 |
| **语义冲突（两套模型做同一件事）** | 上游 `project_scope_mode` + `ProjectContextResolver` / `ProjectScopedQueryService`（`c6be545`）vs fork `api.tenant` → `ResolveTenant` + `personal_access_tokens.site_id`；上游四级 RBAC（`app/Models/Admin.php`）vs fork 的 `canManageProtectedWorkflows()` 二分；上游 projects 隔离 vs fork 知识库 K1–K7。共用基线 `ResolveCurrentSite` 不算冲突项 | 只有走 §6 路线 B 才需要先定权威模型；路线 A 逐文件摘修复可绕开 |
| **可自动合并（新增为主）** | `lang/{en,pt_BR,zh_CN,zh_TW}/admin.php`、`resources/views/admin/layouts/app.blade.php`、`resources/views/components/admin/v3/{sidebar,dialogs}.blade.php`、`resources/views/admin/articles/{index,form}.blade.php`、`resources/views/admin/analytics/_navigation.blade.php`、`resources/css/app.css`、`tests/Feature/AdminUiV3ShellTest.php`、`tests/Unit/AdminWelcomeIntroCopyTest.php`、`.env.example`、`.env.prod.example`、`routes/console.php`、`app/Services/GeoFlow/TaskLifecycleService.php`、`app/Providers/AppServiceProvider.php`、`app/Http/Controllers/Admin/{Article,ArticleAiOptimization}Controller.php` | 常规三方合并，合并后跑闸门 |
| **fork 删除、上游仍在用** | `app/Services/Admin/AdminWelcomeModalService.php`、`app/Support/AdminWelcome/{intro_copy,update_welcome_copy}.php`、`tests/Unit/AdminWelcomeIntroCopyTest.php`（`a081fbb` 移除了 AdminWelcome 弹窗模块，路径都在 `app/Services/Admin/` 下，不是 `app/Services/AdminWelcome/`）。上游另外还新增了 `tests/Feature/AdminWelcomeModalTest.php`、`tests/Unit/AdminWelcomeUpdateCopyTest.php`，fork 侧从未有过，合并时会一起带进来 | **已定并执行（2026-12-10，`7d0717bc`）**：摘 #173 时选择「不恢复模块、也不带上这 3 个测试」，用 `git cherry-pick -n` + `git rm -f` 把上述 6 个文件全部挡在提交外，因此**无需删除任何 fork 已跟踪文件**（红线不触发）。路线 B 全量合并时同一口径复用 |

## 6. 跟版策略建议（方向：只把上游拉进 fork，不回流）

### 先选路线：既然不回流，全量跟版就不是必做项

不向原版提交，意味着跟版唯一的收益是**拿到上游的修复与新特性**，代价是**每次都要重解 §5 的冲突**。所以按“要不要上游那几个新特性”分岔：

| 路线 | 内容 | 何时选 | 需要 Step 2 决策吗 |
| --- | --- | --- | --- |
| **A · 只摘修复（推荐）** | 按重叠度从低到高 cherry-pick：`970d42a`(#170 文档/版本) → `afdbac9`(#165 火山 embedding 契约) → `173ef26`(#175 正文超时 600s) → `6976eec`(#176 GLM 思考预算) → `bb8bde2`(#168) → `dc98f24`(#169) → `4bac61b`(#171 生产安装/升级) → `66d8c70`(#178 质检调度/共享 Blade) → `147f932`(#167) → 最后 `8b32e2c`(#173，8 处重叠、含 `resources/css/app.css`，需手工挑 hunk)；`c6be545`(#182) 单独评估；**不引入 `29a6c82`(#184)** 的 projects / 城市分站 / 四级 RBAC | 只想要上游已修好的安装升级、AI 通道与调度修复，不打算换掉自己的租户模型 | **不需要** —— 绕开两套模型正面对撞 |
| B · 全量跟版到 3.2.1 | 13 个提交整体并入新分支（含 #184，200 个文件、撞 fork 侧 22 个），按 Step 2 定权威租户模型后改写 fork 侧调用点 | 明确要用上游的项目/城市分站/四级角色后台，且接受重写 K3 检索隔离、Admin 站点筛选器、品牌监测归属校验 | 需要 |
| C · 冻结不跟版 | 停在当前基线，只维护自己的功能 | 产品已按 fork 形态交付、不打算吸收上游 | 不需要 |

> 路线 A 的实测重叠度（`§5` 的命令可复算，格式「撞 fork 侧文件数 / 该提交改动文件数」）：`970d42a` **0**/10、`afdbac9` **0**/12、`173ef26` **0**/7、`6976eec` **0**/7、`bb8bde2` 1/14（仅 `composer.lock`）、`dc98f24` 1/15（仅 `composer.lock`）、`4bac61b` 2/11（仅 `.env.example`、`.env.prod.example`）、`66d8c70` 3/44、`147f932` 4/11、`df77389` 3/17、`8b32e2c` 8/50、`c6be545` 2/27、`29a6c82` **22/200**。
>
> `c6be545`(#182) 是路线 A 的**例外，不能单独摘**：它把 `Admin::canUseApiTokens()` 改成 `$this->adminRole()->supportsApiTokens() && ! $this->usesAssignedProjectScope()`，而 `usesAssignedProjectScope()` 是 #184 引入、fork 侧根本不存在的方法（`git grep -c usesAssignedProjectScope dev-local -- app` 为空）。单独 cherry-pick 会让每次 `canUseApiTokens()` 调用抛 `Call to undefined method`，直接打断 API 令牌路径。若只要安全收益，就照 fork 自己的 `85d5745` 思路补归属校验，把 #182 整条留给路线 B。`df77389`(#166 出站代理) 也不算“零冲突”：撞 `.env.example`、`app/Providers/AppServiceProvider.php`、`config/geoflow.php` 三处（后两个在 §5 的硬冲突档），且它还会顺手改 `docs/agent-config/AGENTS.md` —— 摘时必须按新「提交」条款第 5 条保留该文件的私有版口径，别让上游把「对 `main` 开 PR 并合并」的流程带回来。
>
> 每摘一个提交都要跑 §6 Step 0 的闸门；`composer.lock` 相关的 #168/#169 需要在干净树重跑 `composer update` 目标包，别手改锁文件。

### 路线 A 执行结果（2026-12-10，落在 `dev-local`）

已摘 8 个全量提交 + 1 个部分摘取（`7d0717bc`，见表格末行）。2026-12-10 逐笔核验 `git show -s --format=%B <c> | grep -c 'cherry picked from'`：`e3cf30a`/`de4965a`/`3ea2faa`/`653c668`/`bdbd590`/`abd4c69`/`c7d17d7` 各 1 条 trailer；**`b3d3f60` 与 `7d0717bc` 是 0**，只能靠提交说明里的上游 SHA 追溯：

| 本地提交 | 上游 | 内容 | 冲突处理 |
| --- | --- | --- | --- |
| `e3cf30a` | `bb8bde2` (#168) | 分类年度筛选、托管主题访问、依赖安全更新 | 无冲突（`composer.lock` 自动三方合并） |
| `de4965a` | `147f932` (#167) | 关键词采集成功标记与重采样 | 无冲突 |
| `3ea2faa` | `173ef26` (#175) | 正文请求超时 600 秒 | 无冲突 |
| `653c668` | `6976eec` (#176) | GLM Preview 思考预算与安全诊断 | 无冲突 |
| `bdbd590` | `afdbac9` (#165) | 火山引擎官方多模态 embedding 契约 | 无冲突 |
| `abd4c69` | `dc98f24` (#169) | 3.x 模板兼容 + 安全补丁 | 无冲突 |
| `b3d3f60` | `970d42a` (#170) | 3.2.1 README（6 语种）、`version.json`、发布元数据测试 | 中英文 CHANGELOG 冲突：先保留 fork 版，随后**把上游 v3.2.1 小节并回**（否则 `SecurityReleaseMetadataTest` 要求的 `## 2026-11-08 / ### v3.2.1` 缺失） |
| `c7d17d7` | `4bac61b` (#171) | 3.2.1 生产安装与升级说明、Updater 0.5.0 | CHANGELOG 冲突按上游取 `## 2026-11-10`（同提交的测试与 `version.json` 已把发布日改为 11-10，取 fork 侧会红） |
| `7d0717bc` | `8b32e2c` (#173) | **部分摘取**：后台控件共享箭头层 `public/assets/css/admin-controls.css`（+130，`--gf-control-chevron`）、间距预览页 `public/previews/geoflow-dropdown-spacing.html`（+298）、30 余个后台 Blade/JS 的 `gf-disclosure` 与 `select` 箭头改造，连同上游两条闸门 `tests/JavaScript/admin-controls.test.js`、`AdminLeadFormsTest`/`AdminLoginPageTest`/`AdminUiV3ShellTest` 的断言更新，以及 `docs/CHANGELOG.md`/`CHANGELOG_en.md` 条目。43 文件 +632/−94 | 需挡掉的 6 个文件全部是 **fork 已按品牌删除的 AdminWelcome 模块**（`app/Services/Admin/AdminWelcomeModalService.php`、`app/Support/AdminWelcome/{intro_copy,update_welcome_copy}.php`、`tests/{Unit/AdminWelcomeIntroCopyTest,Feature/AdminWelcomeModalTest,Unit/AdminWelcomeUpdateCopyTest}.php`）⇒ `git rm -f` 不引入，**不恢复模块**；`docs/agent-config/AGENTS.md` 用 `git checkout HEAD --` 保留私有口径；另需分叉适配：fork 独有的 GEO 改写模式下拉（`resources/views/admin/articles/form.blade.php:1270`）自带一层 `absolute` chevron，与共享箭头重复，删掉该 `<i>` 后 `admin-controls.test.js` 的「只保留一个共享箭头」断言才成立 |

未摘的 4 个上游提交与原因：

| 上游 | 原因 |
| --- | --- |
| `29a6c82` (#184) | 路线 A 明确排除：projects / 城市分站 / 四级 RBAC，撞 fork 侧 22 个文件 |
| `c6be545` (#182) | 见上方“例外”说明，单独摘会让 `canUseApiTokens()` 调用未定义方法 |
| `df77389` (#166) | 需要 `config/geoflow.php` 与 `AppServiceProvider.php`，**当前被并行会话占用（未提交）**；且会改 `docs/agent-config/AGENTS.md` |
| `66d8c70` (#178) | 需要 `config/horizon.php`、`routes/console.php`、`app/View/Composers/SiteLayoutComposer.php`、`docker-compose.yml` —— 前三个在并行会话的未提交改动里，cherry-pick 会覆盖他人的在制工作，**挂起等对方提交** |

闸门复跑（先 `artisan config:clear && route:clear`，原因见 §7#9）：`AdminUiV3RouteRegistryTest` OK 11/2046；`AdminLocaleSwitchTest` OK 4/60；`ReleaseVersionMappingTest` OK 5/15（当时需覆盖 `.env` 的陈旧 URL；该 URL 已于同日修正，现在与 `SecurityReleaseMetadataTest` 一起 **OK 9/123** 无需覆盖，见 §7#10）；`VolcengineMultimodalEmbeddingRouteTest`+`WorkerExecutionServiceMaxTokensTest`+`AdminAiModelsPageTest`+`AdminAiVisibilityAnalyticsTest`+`CategoryYearFilterTest`+`KnowledgeChunkEmbeddingSyncTest`+`ArticlePermalinkRoutingTest` 合计 178/960 断言，仅 1 例失败且属并行会话未提交的 llms.txt 改写（`SiteDiscoveryController::llms()` 被改成 `'# '.$resolvedSiteName` 并新增 `## Site`/`## About / Canonical Entity`），与跟版无关。主题包相关测试仍撞 §7#3 的 Windows 路径守卫。

`7d0717bc`(#173) 摘取后的闸门（同日，提交后复跑）：JS 侧 `node --test tests/JavaScript/*.test.js` → **302/302 全绿**（含新增 `admin-controls.test.js` 11 例）；PHP 侧 `AdminUiV3RouteRegistryTest|AdminUiV3ShellTest|AdminLoginPageTest|AdminLeadFormsTest|AdminArticlesPageTest|AdminArticleAssistantTest|AdminPageDescriptionPunctuationTest` → **90 tests / 3059 assertions，仅 1 例失败**，且是 §7#1 的存量页脚红（`1 is identical to 6`，`AdminUiV3ShellTest.php:129`），不是本次引入。`AdminUiV3FullPageSmokeTest` 的 2 例 error 是 §7#3 的 Windows `assertChain()` 守卫（本机 `Storage::disk('local')->path('')` 实测返回 `D:\wwwroot\GEOFlow\storage\app\private\`，无前置 `/` 必然 `invalid_path`；该守卫另依赖 `0170000`/`0040000` POSIX 模式位），与暂存集**零交集**（`git diff --cached --name-only` 不含 `app/Support/Site/`、`tests/Support/`）。

### Step 0 · 先把 fork 自己的闸门跑绿（不带上游改动）

在干净工作区上只跑：

```bash
php artisan config:clear && php artisan route:clear
vendor/bin/pint --test
php scripts/export-management-coverage.php --check      # 需要 --check 前先重算产物
vendor/bin/phpunit tests/Feature/AdminUiV3RouteRegistryTest.php \
                   tests/Feature/AdminUiV3FullPageSmokeTest.php \
                   tests/Feature/AdminUiV3ShellTest.php
```

现在就能绿的：`AdminUiV3RouteRegistryTest`（11 tests / 2046 assertions，含本次新增的侧栏守卫用例）。
需要先决策的：footer 测试、export coverage 产物（§7）。

### Step 1 · 做一次“只演练不落盘”的合并（**仅路线 B**）

```bash
git switch -c merge/upstream-3.2.1 dev-local
git merge --no-commit --no-ff origin/main   # 只看冲突，不提交；随时 git merge --abort
git diff --name-only --diff-filter=U        # 冲突清单，应与 §5 的“硬冲突”一致
```

演练结果用于估工，不要在这个分支上直接改代码。

### Step 2 · 先定租户/权限权威模型（**仅路线 B 需要**，这是全量合并的唯一决策点）

三选一。既然确定不回流上游，第 1 项的代价比原来看起来更高（要重写 fork 自己的隔离逻辑），建议**先按路线 A 走，把这条决策推迟到真的需要上游项目后台时**：

1. **上游为准**：以 `projects` + `city_subsites` + 四级角色 + `ResolveCurrentSite` 为权威租户层，把 fork 的 `api.tenant` 中间件与 `site_id` 迁移**降级为兼容层**（只保留 `personal_access_tokens.site_id` 作为历史数据列，新逻辑走上游 project scope）。代价：fork 侧要重写 K3 检索隔离、Admin 站点筛选器和品牌监测的租户归属校验；收益：以后跟版不再撞车。**只有你确实要用上游的项目/城市分站后台时，这个代价才划算。**
2. **fork 为准**：把 fork 的 `api.tenant` + `site_id` 保留为权威，上游 `projects/RBAC` 先不合。代价：等于放弃上游安全加固（#182 是安全类），后续每次跟版都要重解同一批冲突。
3. **分区共存**：知识库/诊断/品牌监测继续走 fork 的 `site_id`，站点/内容/发布走上游 project scope。代价：两套上下文同时存在，最容易出越权；只有在上游模型改动成本实在过高时才选。

> 无论选哪个，**先跑上游的 `tests/Feature/AdminProjectScopingTest.php` 和 fork 的多租户测试**，两边断言放在一起看，冲突就是决策清单。

### Step 3 · 正式合并顺序（**仅路线 B**，每步一个提交，便于回滚）

1. 合入上游 B 组（版本/运维）+ C 组（AI 通道），这批只碰 `version.json`、AI 服务与模板兼容，冲突面最小。
2. 合入上游 A 组的外壳部分：`AdminUiRegistry.php` 的 projects / city-subsites 模块 + 对应 `lang/*` + 路由。此处与本次侧栏改动必然冲突，合并后 **重新测量闸门常量**（见下）。
3. 合入上游 A 组的权限部分（`Admin.php` + 中间件 + migrations），按 Step 2 的决策改写 fork 侧调用点。
4. AdminWelcome 已有口径（2026-12-10 定）：**不恢复模块**，合并时把上游那 3 个 AdminWelcome 测试一并排除，做法见 §6 的 `7d0717bc`（`cherry-pick -n` + `git rm -f`，不动 fork 已跟踪文件）。
5. 重算并提交 `docs/api/management-coverage.json`、`docs/api/management-openapi.json`。

### Step 4 · 闸门常量重算（不要手填数字）

合并后 `AdminUiRegistry` 的 shell/endpoint 集合会变，三处常量必须实测后回填：

```bash
# 输出 shell / endpoint / identity 的真实数量
php artisan route:list --columns=name,uri | grep -c '^'
vendor/bin/phpunit tests/Feature/AdminUiV3RouteRegistryTest.php
vendor/bin/phpunit --filter test_every_v3_shell_page_renders_with_review_fixtures tests/Feature/AdminUiV3FullPageSmokeTest.php
```

当前实测值（本次改动后、未合上游）：

| 常量 | 文件位置 | fork 原值 | 现值 | 上游原值 | 合并后预期 |
| --- | --- | --- | --- | --- | --- |
| shell 路由数 | `tests/Feature/AdminUiV3FullPageSmokeTest.php:101`、`tests/Feature/AdminUiV3RouteRegistryTest.php:184` | 131 | **149** | 141 | ≈159，须实测 |
| pageIdentity 数 | `tests/Feature/AdminUiV3RouteRegistryTest.php:228` | 134 | **152** | 144 | ≈162，须实测 |
| endpoint 数 | `tests/Feature/AdminUiV3FullPageSmokeTest.php:171` | 21 | **43** | 22 | ≈44，须实测 |

## 7. 合并前必须处理的存量问题

| # | 问题 | 证据 | 建议 |
| --- | --- | --- | --- |
| 1 | **页脚测试红**：上游要求 6 个外链，fork 只留 1 个 | `resources/views/admin/partials/footer.blade.php` 仅 1 个 `<a href`；`tests/Feature/AdminUiV3ShellTest.php:125` `assertSame(count($expectedLinks), $links?->length)` 断言 6，实测失败 “1 is identical to 6”。引入自 `a081fbb`（该提交把页脚删到 1 个链接，只删了测试里的 25 行、没删这条断言） | 二选一：恢复上游 6 链接（保留 AGPL/发布/文档/作者署名，合规更稳），或改测试为 1 链接并在提交说明里写明产品决策。**建议恢复**：这是 AGPL 项目的显著署名与许可入口 |
| 2 | **CLI 覆盖产物漂移** | `php scripts/export-management-coverage.php --check` → `Management contract drift: docs/api/management-coverage.json`。已提交产物 `admin_route_count: 422`，且 `content-templates / geo-knowledge / geo-verification-reports / citation-verifications` 出现次数 = 0 | 在**干净树**上重跑生成（不带 `--check`）并提交产物。**不要在当前脏树上跑**：脚本按 `admin.*` 全量导出，会把别人未提交的爬虫路由一起烘进产物 |
| 3 | 全页烟雾测试在本机跑不起来 | `app/Support/Site/SiteThemePackageStorage.php:248` `assertChain()` 以 `if (! str_starts_with($absolute, '/'))` 判绝对路径，Windows 盘符路径直接 `invalid_path` → 「模板包包含不允许的路径。」 | Linux CI 正常。本机验证请用 §8 的绕行方式（跳过 `admin.site-settings.theme-packages.*`），或把该守卫改成平台感知判定（需另开一个小改动并单独验证） |
| 4 | 本机 PHP 缺 sqlite 扩展，Feature 测试全挂 | 报 `could not find driver (Connection: sqlite, Database: :memory:)`；`phpunit.xml` 固定 sqlite。DLL 在 `D:/BtSoft/php/83/ext` 但未启用 | 临时：`D:/BtSoft/php/83/php.exe -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit …`；长期：在 `php.ini` 启用（属系统配置改动，需你授权） |
| 5 | ~~**`public/info.php` 是 `<?php phpinfo();` 且已入库**~~ **已删除** | 2026-12-10 维护者授权后 `git rm public/info.php`（该文件由 fork 在 `9009bc5` 引入，非上游自带） | 该文件在 `public/` 下 = 站点根，生产可达即泄露 PHP 版本/路径/环境变量。全仓 grep 无任何代码引用它（只有本文档提及），删除无回归。**部署侧的 phpinfo 探测检查仍建议加** |
| 6 | 根目录遗留调试脚本 | `test-skill-integration.php`（117 行，`04f207b` 引入，用法写在文件头注释） | 建议移入 `tests/`。**注意它不在 `public/` 下，正常 Nginx 站点根指 `public/` 时公网不可达**，风险远低于 #5；仍属删除/移动文件，等确认 |
| 7 | 新模块视图基本是硬编码中文 | 例：`resources/views/admin/geo-verification-reports/show.blade.php:12` “GEO 验证报告详情”、`:53` “报告摘要”、`:133` “优化建议”、`:157` “完整报告”、`:174` “元数据”；`app/Services/GeoFlow/GeoVerificationReport/GeoVerificationReportService.php:456` 报告 HTML 内 “GEO 验证报告”、`:441` 评分等级 “优秀/良好/及格/需改进” | 与上游 7 语种约定不一致。合并后统一补 `lang/*/…`；本次只补了**导航与页面标题**的 i18n（见 §8） |
| 8 | 版本落后且标签语义混乱 | fork `version.json` = 3.2.0-beta.2，上游 = 3.2.1；本地 `v3.2.1` 标签指向上游提交 `4bac61b` | **已随路线 A 解决版本 half**：摘 `970d42a`/`4bac61b` 后 `version.json` = `3.2.1`、`release_date` = `2026-11-10`。标签仍混乱：本地 `v3.2.1` 指向上游提交，跟版后给 fork 自己的发布打独立标签（如 `v3.2.1-geo.1`），别复用上游标签名 |
| 9 | **`bootstrap/cache/config.php` 会让所有 `RefreshDatabase` 测试假性报错** | 为本地站点预览跑过 `artisan config:cache` 后，缓存里写死 `'env' => 'production'`；`Tests\TestCase` 虽然把 `APP_ENV` 设成 `testing`，但缓存配置优先级更高 ⇒ `migrate:fresh` 认为是生产库、弹交互确认 ⇒ `Mockery\Exception\BadMethodCallException: Received Mockery_1_Illuminate_Console_OutputStyle::askQuestion()`，一次跑 6 个文件就是 160 errors / 45 assertions | **跑 Feature 测试前先 `php artisan config:clear && php artisan route:clear`**（route 缓存同样会让路由闸门测的是旧路由表）。验证过：清缓存后 `AdminLocaleSwitchTest` 从 4 errors 变 OK 4/60。不要把 config 缓存留在仓库里 |
| 10 | ~~本机 `.env` 的更新元数据 URL 陈旧，导致 2 例单元测试红~~ **已修复** | `.env:213` 原先仍是 `https://raw.githubusercontent.com/yaojingang/GEOFlow/main/version.json`，而路线 A 摘进来的 `.env.example:210` / `.env.prod.example:189` 已改为 `https://github.com/yaojingang/GEOFlow/releases/latest/download/version.json`；`tests/Unit/ReleaseVersionMappingTest.php:52` 断言两者一致 ⇒ 2 failures | 2026-12-10 维护者授权后已把 `.env:213` 同步成 releases/latest，实测 `ReleaseVersionMappingTest` + `SecurityReleaseMetadataTest` → **OK 9 tests / 123 assertions**（不再需要环境变量覆盖）。`.env` 未入库，无需提交 |
| 11 | **API 测试闸门自 2026-11-08 起就是红的，且台账里没有任何记录**（2026-12-19 查出并修复） | K2/K4 把 `tasks` / `materials` / `geo-diagnosis` / `brand-monitor`（读写两组）挂上 `api.tenant` 时，只改了路由和新写的多租户用例，**没回头改存量 API 测试**：未绑租户又不带 `X-Site-Id` 的 Token 会在 scope 判定之前被 `ResolveTenant` 以 422 `tenant_required` 拒掉 ⇒ 存量断言（403/404/409/200）集体变红。红在 **7 个已提交文件、90 failures + 2 errors**：`ApiV1ContractTest` 20F、`ImageLibrarySecurityTest` 32F+2E、`AdminAiModelEntryAccessTest` 19F、`ApiManagementOperationTest` 8F、`TaskDLibraryHardeningTest` 7F、`TopicIntegrationSafetyTest` 3F、`UrlChangeSecurityTest` 1F | **已修**：新增 `tests/Support/TenantApiTokens.php`（`tenantToken()` 走框架 `createToken()` 签发后回填 `oauth_access_tokens.site_id = 7`，与 `CrawlerMonitorApiTenantIsolationTest` 里已跑通的写法同源），7 个文件统一挂这个 trait，不再各写内联 helper；`ApiV1ContractTest` 的知识库夹具补 `site_id`——全局库（空 `site_id`）对租户只读，`global_knowledge_readonly_for_tenant` 的写保护会先于「被引用不可删」返回 403，夹具不绑租户就测不到目标分支。跨租户隔离本身的断言仍归 `tests/Feature/MultiTenant/`。**流程侧**：租户/路由类改动后必须跑全量 Feature 批，只跑新增用例抓不到这种红 |
| 12 | 本机两个 PHP CLI 各自只能跑绿一半套件，会伪装成代码红 | `D:/BtSoft/php/83/php` 的 `php.ini` 未启用 `pdo_sqlite`/`sqlite3`（`--ri pdo_sqlite` 直接报 “Extension not present”）⇒ Feature 整文件 `could not find driver`；PATH 上的 8.2.20 有 sqlite，但 `disable_functions` 禁了 `symlink` ⇒ 模板包类用例报 `Call to undefined function symlink()` | 批跑固定用 `php83 -d extension=pdo_sqlite -d extension=sqlite3`（内存 `-d memory_limit=1024M`）；换二进制后的结论不可互相引用，验证记录里要写实际执行的命令 |
| 12b | **同一个用例在 8.2 绿、8.3 红**（2026-12-19 抓到并已修） | `ImageLibrarySecurityTest::test_registry_mutex_preserves_a_legacy_file_after_the_cache_lease_is_lost` 在失去缓存租约后复用同一条 observer 连接重试清理：8.2 的 sqlite 驱动会自行放开，8.3 报 `SQLSTATE[HY000]: General error: 5 cannot commit transaction - SQL statements in progress` ⇒ 清理计数 1 ≠ 0。真实部署里重试来自另一个请求的干净连接，用例复用了带未完成事务的句柄，断的是驱动时序而不是互斥语义 | 已在用例里给重试前 `DB::purge('path_observer')` 换新句柄；两个二进制各跑单例 2 次 + 整套件 1 次全绿（62 tests / 315 assertions）。**结论：凡涉及 sqlite 并发/锁的用例，必须两个 CLI 都跑过才算数** |
| 13 | ~~`TopicIntegrationSafetyTest` 里有一处断言是死代码~~ **已修复 2026-12-19** | `test_final_api_tasks_write_without_publish_scope_cannot_activate_auto_publish` 在 `assertForbidden()` 之后紧跟 `return;`，后面三行永不执行；且那段死代码要求「任务已建出来」，与它上面「任务不存在」的活断言自相矛盾——是权限行为改成整体拒绝之后遗留的残骸 | 已删死代码，改为断言错误码 `forbidden` 与 `error.details.required_scope = articles:publish`，让用例 certify「因缺发布权限被拒」而不是「被任意 403 挡回」；断言 2→4。反向证伪：把期望错误码换成假值 → 用例红；还原 → 8.2 与 8.3 各跑整套件 **OK 13 tests / 53 assertions** |
| 14 | **全量 Feature 批必须串行跑**（2026-12-19 实测踩到） | `Storage::fake('local')` 的测试盘落在仓库共享路径 `storage/framework/testing/disks/local/`。两个 phpunit 进程并发跑模板修订类用例时，A 的清理会删掉 B 正在读的修订文件 ⇒ `file_get_contents(...revisions/<uuid>/...blade.php): Failed to open stream`、期望 200 变 404。当天一轮里同时挂着两个写手，汇总出现 `rows=74 expect=38`，其中 4 条非绿全是这个原因，不是代码红 | 批跑脚本自带 `rows == expect` 自检，不等就**整轮作废重跑**，不要挑单条判读；日志与汇总文件按批次命名空间分开，避免复用同名 `ten_*.log` |
| 15 | `AdminDistributionPageTest` 在 HEAD 上就是红的（存量，与本批无关） | 该套件里 2 条用例挂在同一症状：导出后的目标站点包用 `php -S` 起子进程后，`GET /robots.txt` 与 `GET /permalink-<slug>.html` 都返回 **404**（`tests/Feature/AdminDistributionPageTest.php:3206`、`:3326`），汇总 `Tests: 96, Assertions: 961, Errors: 1, Failures: 1`。定责证据（2026-12-19，三段串行）：带爬虫/批次一改动跑 8.2 = 同样数字；把 13 个在飞件逐个还原到 `d162dbd8` 后跑 8.3 = **同样数字**；还原复跑 = 同样数字。断言数一模一样说明这批改动完全没碰到该套件的执行面 | 属存量缺陷，另案处理（怀疑方向：包内静态文件落盘时机与 `php -S` 无 router 的 404 语义，不是 `RobotsPolicy` 内容本身——该用例断言的是包内自带的 robots 渲染器）。**别把它记成「本批引入的红」**；修复前跑全量批以 `1E+1F` 为该套件的已知基线 |
| 16 | ~~对外 API 台账与更新日志落后于路由~~ **已补齐 2026-12-19** | 台账由 `scripts/export-management-coverage.php` 生成，口径是 **`admin.*` 后台路由 + CLI/运维操作注册表**，不含 `api.v1.*` 对外接口——所以 11 月的 `geo-diagnosis`/`brand-monitor` 与本次的 `crawler-monitor` 三组端点从来不在里面，这不是漏项而是口径。真正的漏项是 `docs/api/management-coverage.json` 停留在 2026-10-31，落后了本机已提交的后台路由 | 已重跑导出：`{"admin_routes":503,"legacy_operations":39,"management_operations":24}`，并用脚本自带的 `--check` 模式复验（rc=0，与代码同步）；变更 1 个文件 `+739/-10`，全是后台路由条目补录。中英更新日志补 2026-12-19 段（4 条），`.env.example`/`.env.prod.example` 补 10 个新变量（爬虫 7 + 抓取策略 3），两份都用 phpdotenv 实际解析过。**遗留**：台账没有测试闸门，下次动后台路由仍会悄悄过期；`api.v1` 对外接口至今没有机器可读台账 |
| 17 | 本机数据库落后于已提交迁移 | `php artisan migrate:status` 在本机（`geo_flow` @ 25433，PostgreSQL 17）显示 **2 笔 Pending**：`2026_12_01_000001_create_crawler_telemetry_tables` 与 **`2026_12_18_090000_create_local_entities_table`（线下实体，12-18 就提交了却从未在本机落库）**。另外本机 `D:\pgsql17` 实例默认没启动，只有宝塔的 pgsql16（5432）在跑，连不上时先跑 `D:\pgsql17\pg-start.bat` | 2026-12-19 按授权只跑了爬虫这一笔（`--path` 限定，batch 8），建表后逐表核对列数 20/15/15/10/14；并用真实 PostgreSQL 跑通运行时冒烟：同一批次连续上报两次后，日聚合按主键累加而非覆盖（请求数累计为 2），未匹配域名留在隔离明细（1 条）、无法识别的 UA 计入跳过（1 条），跑完按主键清理，服务器/站点/明细/日聚合/热词五个计数全为 0。**线下实体那笔仍未落库**，等你决定是否补。**生产侧上线清单**：跑迁移 → 起 `crawler-ingest` 队列消费者 → 用 `geoflow:crawler-server-create` 或运维接口为每台客户机签发上报凭证 → 客户机装采集端；只改配置不改代码的开关是 `.env` 里那 10 个新变量。**后台缺口已于 2026-12-21 补齐 A/B/C**（A `cdb78259`、B `98b60492`，C 见本段后续交付记录）；登记与维护走管理员会话和 CSRF，装机凭证仅签发响应出现一次，无需管理 API Token。接手文档 `docs/plans/2026-12-19-crawler-monitor-admin-handoff.md` 的历史现状不改写；本批未操作业务数据库，客户自助后台仍待站点归属与数据库变更的单独授权 |
| 18 | **后台 shell 页总数是写死断言，新增后台页面必然踩红** | `tests/Feature/AdminUiV3FullPageSmokeTest.php:101` 用 `assertCount(149, $shellRoutes)` 钉死「分类为 shell 的 GET 后台路由」条数。计数 `149` 是我在 `4e91a67a`（侧栏入口补齐）写的，之后 `02cfa5af` 新增线下实体模块带来 `admin.local-entities.index/create/edit/show` 四条 shell 页却没同步这个数字 ⇒ **当前 HEAD 上该用例就是红的**：`Failed asserting that actual size 153 matches expected size 149`（实跑于 2026-12-19，8.2 CLI，单用例 1 test / 1 assertion）。定序证据：`git merge-base --is-ancestor 4e91a67a 02cfa5af` 返回真 | 这是**约定缺陷不是逻辑缺陷**：任何新增后台页都要手动改这个数字，而它不会因为别人加了页面而通知后来者。**建议**改成动态基线（例如从清单文件读期望值，或断言「集合等于快照」并把快照纳入版本控制），否则每个并行窗口都要重新踩一遍。**A/B/C 已处置计数**：149 → 153 由线下实体贡献 4；A 两页总览/未归属 → 155；B 服务器/站点管理新增 7 个 GET shell → 162，并补线下实体/服务器/站点的路由参数夹具。C 一键登记复用现有创建页，不新增 shell，CSV 为 download，故 shell 仍 **162**、页面身份 **167**；download GET **10 → 11**，管理台账 **503 → 505（A）→ 518（B）→ 519（C）**，legacy/management 操作始终 39/24。全页骨架单例实际通过 **1 test / 1537 assertions**；不能称整份全页测试绿，辅助流仍有既有缺参异常（见 #19） |

### 2026-12-21 爬虫后台 C 阶段验收补充

- **补录存量红 #19（非本批引入）**：整份 `AdminUiV3FullPageSmokeTest` 的辅助 GET 流在 `admin.articles.ai-quality.optimization.geo-tier` 因缺少文章参数抛 `UrlGenerationException`。B 阶段已用修改前 HEAD 版本重现同一异常；本批仅同步 download 计数 10→11，不修改该文章模块或其夹具。骨架单例通过与整文件存在错误分别报告；分销套件 #15 的 1E+1F 本批未重跑。
- **交付与授权边界**：P4 已接入 P3 创建表单，GET 仅预填、POST 经现有超管和 CSRF 写入口；登记后新请求归属、旧请求保留隔离状态。历史已登记域名（含别名）显示所属站点，暂停状态显示原因，不再次引导创建。D6 日聚合 CSV 已交付并登记 download；D4 客户自助后台未实现，因站点授权模型与数据库改造未获单独授权。本批无业务数据库操作、无 push、无生产部署。
- **操作记录与验收范围**：以下为阶段 C 的真实请求记录；PHP 自动化使用真实会话登录、CSRF、上报网关、同步队列与 SQLite `:memory:`。采集端在隔离夹具中模拟，未连接客户机、未安装 Linux/Windows 采集程序，因此不宣称生产装机验收完成。

#### 阶段 C 请求记录与浏览器验收边界

隔离预览监听 `127.0.0.1:18783`，使用真实 Laravel HTTP 内核、内存数据库和专用测试管理员。下面只记录方法、地址与状态码，不记录一次性凭证、Cookie 或表单令牌。创建客户机响应中核对一次性凭证区域及 Linux/Windows/cron 三类安装文本；第一次模拟采集进入未归属桶，从页面实际链接打开预填表单并登记后，第二次模拟采集进入日聚合。

```text
GET /geo_admin/login 200
POST /geo_admin/login 302
GET /geo_admin/crawler-monitor/servers/create 200
POST /geo_admin/crawler-monitor/servers 200
POST /api/v1/crawler-telemetry/ingest 202
GET /geo_admin/crawler-monitor/unmatched 200
GET /geo_admin/crawler-monitor/sites/create?primary_domain=browser-client.test 200
POST /geo_admin/crawler-monitor/sites 302
POST /api/v1/crawler-telemetry/ingest 202
GET /geo_admin/crawler-monitor/unmatched 200
GET /geo_admin/crawler-monitor 200
GET /geo_admin/crawler-monitor/daily.csv 200
```

实取收据：`database=sqlite::memory: servers=1 sites=1 daily_requests=1 unmatched_requests=1 management_api_tokens=0 token_in_audit=false`。浏览器实读确认：预填主域名为 `browser-client.test`、登记后不再给重复创建链接、历史桶显示已登记归属、总览显示该客户和 GPTBot、CSV 返回日聚合列。

**§6.7 原生操作补验（产品版本 `4a19f40c`）**：此前登录点击不提交的原因是 SDK 目标标签与面板可见标签不一致。改用原有可见标签后，登录、客户机创建、未归属登记链接、站点保存、自定义日期筛选和 CSV 下载均由浏览器原生操作完成；没有脚本点击、直接提交表单或注入登录 Cookie。采集上报仍由隔离预览夹具模拟真实网关请求，不代表客户机装机验收。原生 CSV 下载的网络记录为 `GET /geo_admin/crawler-monitor/daily.csv?date_from=2026-12-21&date_to=2026-12-21&monitored_site_id=1 200 text/csv`；下载参数与当前站点及日期一致，CSV 内容断言复用下方已通过的 Feature 测试，不声称读取了浏览器最终保存文件。

- **闭环与边界**：空客户机表单被浏览器必填校验阻止，未发出 POST；填写后创建成功，核对一次性凭证和三类安装文本。登记站点后实取 `servers=1 sites=1 daily_requests=1 unmatched_requests=1 management_api_tokens=0 token_in_audit=false`；未归属页面显示原站点归属且 `registrationLinks=0`。后续原生打开部署页，`plainTokenVisible=false tokenBlock=false commandBlocks=3`，不再显示明文凭证。
- **真实截图与窄屏**：取得内置浏览器 868×857 的预填表单截图，以及原生拖动应用面板后 397×857 的总览、未归属列表、站点编辑表单和 pt_BR 部署页截图。四个窄屏页面均 `overflow=false`；总览表格和部署代码块在各自容器内横向滚动，公共菜单原生打开和抽屉内部关闭按钮均有效。截图只在安全页面显示，未输出一次性凭证截图；未写截图文件。SDK 截图仍间歇报 `NATIVE_BROWSER_VIEWPORT_UNAVAILABLE`，这些失败不计通过，使用实际可见面板截图和随后成功的浏览器截图核验。静态代理补齐真实 PWA 文件后，主要 CSS/JS 均 200，部署页控制台错误记录为 0，不修改产品代码。
- **葡语与预览限制**：原生切换 pt_BR 后部署页文案与复制按钮已翻译。隔离预览的语言切换曾回跳到 `/geo_admin/recent?limit=10`，随后用已观察到的部署地址打开验证；不据此宣称语言切换返回路径验收通过，也不在本批修公共语言切换。
- **仍未闭合：剪贴板成功路径**。原生点击 Linux 安装文本复制按钮，页面显示“复制失败，请选中文本手动复制，或使用 HTTPS 访问。”；现场 `secure=true focus=true clipboardAvailable=true`，但浏览器 `clipboard-write` 权限为 `denied`。失败反馈通过，成功写入剪贴板未验收；未擅自更改权限或绕过限制。按维护者选择“先补齐验收”，本批暂不推送。
- **清场**：恢复应用面板至原来的 868 像素页面宽度，隔离 PHP 正常退出（exit 0）、HTTP 监听关闭、临时脚本删除；实查 `TEMP_SCRIPTS_REMAINING=0 PREVIEW_PROCESSES=0 PREVIEW_LISTENERS=0`。保留原有浏览器标签，不删除用户标签；SDK 拒绝恢复 `about:blank`，未绕过导航限制。

#### 阶段 C 原始判定行

Feature 批次串行，测试前清配置和路由缓存。PHP 8.3.36 使用临时参数 `-d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=1024M`，不修改系统配置；PHP 8.2.20 使用现有 SQLite 扩展。反向破坏验证关闭 CLI opcache，逐项还原原始字节后再跑双 CLI 回归。

```text
ROUTES checked=16 MISSING=0 shell=11 download=1 redirect=4
LOCALES en module=154 pages=9 MISSING=0
LOCALES es module=154 pages=9 MISSING=0
LOCALES ja module=154 pages=9 MISSING=0
LOCALES pt_BR module=154 pages=9 MISSING=0
LOCALES ru module=154 pages=9 MISSING=0
LOCALES zh_CN module=154 pages=9 MISSING=0
LOCALES zh_TW module=154 pages=9 MISSING=0
{"admin_routes":519,"legacy_operations":39,"management_operations":24,"mode":"checked"}
FALSIFY prefill EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY link-parameter EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY role-link EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY alias-owner EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY ip-link EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY csv-site-scope EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY csv-link-scope EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY download-class EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY shell-count EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY seven-locales EXIT=1 RESTORED=YES VALID_RED=YES
FALSIFY checked=10 MISSING=0
CHAIN login=302 server-form=200 server-create=200 commands=3 token=once ingest-before=202 unmatched-link=1 prefill=200 site-create=302 ingest-after=202 daily=1 historical-unmatched=1 management-api-tokens=0 csrf=enabled
```

其中 `shell=11` 是爬虫模块分类（9 个 GET 页面加 2 个一次性渲染 POST），不是全局 shell GET 页数；全局仍为 162。测试输出分别为：

- 爬虫管理整文件：`OK (38 tests, 415 assertions)`。
- 爬虫接口、后台路由注册与 pt_BR 覆盖批：`OK (25 tests, 2486 assertions)`。
- 证伪还原后两部分合跑，PHP 8.3.36 与 PHP 8.2.20 各自：`OK (63 tests, 2901 assertions)`；两种 CLI 均输出上面的 CHAIN 行。
- 全页骨架单例：`OK (1 test, 1537 assertions)`；辅助 GET 流：`Tests: 1, Assertions: 36, Errors: 1`，原因是 #19 的既有文章路由缺参。
- 复制脚本 Node 测试：`tests 8`、`pass 8`、`fail 0`；本批未改复制脚本，B 阶段复制行为证伪继续复用。
- 范围内 PHP 格式检查：`PASS 8 files`；`git diff --check` 无错误；管理台账重新生成并以 `--check` 复验。

没有重跑无关分销套件、全量 Feature 或发布流水线，没有迁移、客户机安装、推送或部署。原生补验未修改产品、测试或依赖，复用 `4a19f40c` 的双 CLI 63 tests / 2901 assertions、10 项证伪、路由/七语种及复制脚本证据。C 的功能、原生登记闭环、截图和实际窄屏布局已验证；剪贴板成功路径仍受浏览器权限阻断，公共语言切换回跳在隔离预览中存在上述限制，不宣称全项验收通过。

## 8. 本次交付：四个模块的侧栏入口

`app/Support/AdminUiRegistry.php` 是 V3 侧栏/顶栏的唯一真相源，四个模块此前只在 `routes/web.php` 有路由、在视图里有页面，**没有任何导航项与 pageIdentity**，因此上游一致性闸门在 fork HEAD 上就是红的。本次改动：

1. **导航模块**（`AdminUiRegistry.php` 的 `modules()`）
   - `content_templates` → 内容组，紧跟 `materials` 之后：[app/Support/AdminUiRegistry.php:53](file:///D:/wwwroot/GEOFlow/app/Support/AdminUiRegistry.php#L53)
   - `geo_knowledge`、`geo_verification` → GEO 组，紧跟 `geo-inflow` 之后：[app/Support/AdminUiRegistry.php:97](file:///D:/wwwroot/GEOFlow/app/Support/AdminUiRegistry.php#L97)、[:102](file:///D:/wwwroot/GEOFlow/app/Support/AdminUiRegistry.php#L102)
   - 三个入口 `protected => false`，超级管理员与普通管理员都可见；`citation-verifications` 折叠进 `geo_verification`（其 `index` 路由签名要求 `articleId`，[routes/web.php](file:///D:/wwwroot/GEOFlow/routes/web.php) 中为 `article/{articleId}`，无法作为独立落地页），沿用 `admin.article-diagnosis.*` 折叠在 `geo-diagnosis` 下的既有做法。
2. **顶栏页面身份**（`pageIdentities()`）新增 18 条：[:260](file:///D:/wwwroot/GEOFlow/app/Support/AdminUiRegistry.php#L260) 起，覆盖内容模板 5 页、GEO 知识库 4 页、GEO 验证 4 页（报告列表/详情 + 引用验证列表/详情）、诊断概览/设置、品牌监测、GEO 闭环、关键词拓展预览。图标名逐个在 `public/js/lucide.min.js` 里核对过（`link-check` 不存在，已改 `scan-search`）。
3. **路由分类**（`routeClassification()`）把新增的 JSON/进度类路由显式判为 `endpoint`：[:469](file:///D:/wwwroot/GEOFlow/app/Support/AdminUiRegistry.php#L469) 起 11 行共 20 条模式（`endpoint` 先于 `shell` 判定，所以宽模块通配不会把它们误判成页面）。
4. **i18n 补齐（含一个真 bug）**：`group_geo` / `geo_diagnosis` / `geo_inflow` 三个键**原先只有 zh_CN 有**，其余 6 语种在侧栏会直接显示 `admin.nav.geo_diagnosis` 原文。本次为 zh_TW / en / ja / es / ru / pt_BR 补齐这 3 个存量键，并加上新的 3 个导航键（每语种 `lang/*/admin.php` +6 行）。页面标题：7 个 `lang/*/admin_pages.php` 各 +18 行。
5. **顺带修掉两个只有真打开页面才会暴露的产品缺陷**（否则新入口一点就 500）：
   - 内容模板新建/编辑页 500：`resources/views/admin/content-templates/form.blade.php:146` 的 placeholder 里写了字面量 `{{content_type}}` / `{{keywords}}` / `{{audience}}`，被 Blade 当作常量解析 → `Undefined constant "content_type"`。已改为 `@{{…}}` 原样输出。
   - 验证报告详情页出现两个 `<h1>`：`GeoVerificationReportService.php:456` 生成的报告片段以 `<h1>` 开头，而详情页 `resources/views/admin/geo-verification-reports/show.blade.php:12` 已有页面标题 h1，内联渲染（现 [:165](file:///D:/wwwroot/GEOFlow/resources/views/admin/geo-verification-reports/show.blade.php#L165)）→ 违反 V3「每个页面恰好一个标题」契约。已只在内联渲染时把片段标题降级为 h2（[:163](file:///D:/wwwroot/GEOFlow/resources/views/admin/geo-verification-reports/show.blade.php#L163) 的转换），导出的独立 HTML 仍保留 h1。
6. **闸门更新**：`AdminUiV3RouteRegistryTest`（184 / 228 两处常量 + 新增 `test_fork_geo_modules_expose_sidebar_entries_for_every_role` 侧栏守卫）、`AdminUiV3FullPageSmokeTest`（101 行 131→149、171 行 21→43，并补 4 个模块的夹具与 17 条路由参数）。

**验证证据**（本机 `phpunit.xml` sqlite 内存库，需 `-d extension=pdo_sqlite -d extension=sqlite3`）：

- `tests/Feature/AdminUiV3RouteRegistryTest.php` → **OK 11 tests / 2046 assertions**（含“零未分类 admin GET 路由”“每个 shell 路由有身份”“身份在 7 语种全部解析成功”）。
- 新模块 38 条路由（18 shell + 20 endpoint）逐条请求 → **全部 200，且 shell 页满足 topbar 身份/图标/标题/标题模式契约**；侧栏 HTML 含 `/geo_admin/content-templates`、`/geo_admin/geo-knowledge`、`/geo_admin/geo-verification-reports` 三个入口链接。
- `tests/Feature/AdminUiV3ShellTest.php`、`AdminUiV3RecentPagesTest.php`、`AdminLocaleSwitchTest.php` → 16 tests 中仅 §7#1 的页脚用例失败（fork 存量，非本次引入）。
- `vendor/bin/pint --test`（`app/Support/AdminUiRegistry.php`、`lang/`、两个测试文件、两个 blade）→ **PASS**。
- 上述验证用的临时探针测试文件已删除，未留在仓库里。

**已落盘**：§8 的侧栏交付 + 两个视图缺陷修复，以及本文件与 `AGENTS.md` 规则改写，都已按 pathspec 提交到本地 `dev-local`（`b32a198` 修视图、`4e91a67` 侧栏入口、`06ed38e` 文档与规则，随后是 §6 的 8 个全量跟版提交 `e3cf30a..c7d17d7`，以及 `63e90f7`/`c8605c2`/`d086312`/`24a4d39` 四篇文档与安全处置、`0a82a97` 的 PR #180 取证、`7d0717b` 的 #173 部分摘取）。

**远端状态（2026-12-18 实测）**：`myfork/dev-local` = `aac9fe3`，与本地一致（两次普通快进 `24a4d398..7c4a5f90`、`7c4a5f90..aac9fe32`，均不强制、不带标签）。`origin` 始终只有只读 fetch：`git ls-remote --heads origin` 是上游自带的 63 个分支，**不存在 `dev-local`**，未推送、未开 PR。

**生产状态（2026-12-18 12:15 实测）**：`geo.jiakeyuan.net`（`/www/wwwroot/geoflow`）已从 `9e570c1` 普通快进到 `aac9fe3`，共 35 个提交；`composer install --no-dev --optimize-autoloader` 只做了 5 个 symfony 补丁级更新；6 个增量迁移全部 `Ran`（批次 4，`migrate:status` 的 Pending 数 = 0）；Vite 产物换成本机新建的 31 文件（`manifest.json` md5 `51620c689d2890fa4695b09bdbd889f5` 与本机一致）；`config:cache`/`route:cache`/`view:cache` 重建 + `systemctl reload php83-php-fpm`，全程 18 秒。回滚件在 `/www/backup/geoflow_20261218_120844/`（`geo_flow_pre.dump` 1,128,540 B、`prod_worktree.patch` 140,851 B、旧 `build_runtime`/`build_old`、`crontab.pre`、`prod_head.txt`）。

**没做（等你定）**：页脚 6 外链取舍、新模块视图的完整 i18n 重写、`test-skill-integration.php` 归位、`php.ini` 开启 sqlite、PR #180 遗留工作树与分支清理 —— 见 §9。

## 9. 决策状态

| # | 事项 | 状态 |
| --- | --- | --- |
| — | 跟版路线 | **已定并执行：路线 A**（§6 执行结果） |
| — | AGENTS「提交」条款 | **已改写**（`AGENTS.md` + `docs/agent-config/AGENTS.md`：只提交到本地 `dev-local`，禁止向 `origin` 推送/开 PR） |
| 1 | 本机 `.env:213` 同步成 `releases/latest`（§7#10） | **已授权并执行 2026-12-10**，`ReleaseVersionMappingTest`+`SecurityReleaseMetadataTest` → OK 9/123 |
| 2 | 删除 `public/info.php`（§7#5） | **已授权并执行 2026-12-10**（`git rm`） |
| 3 | 推送 `dev-local` 到 `myfork` 备份 | **已授权并已执行**（范围 `d0863127..24a4d398`，普通快进：不强制、不带标签、不动 `origin`）；后续提交见 #12 |
| 4 | 页脚：恢复上游 6 个外链，还是保留精简版并改测试（§7#1） | 待定 |
| 5 | 根目录 `test-skill-integration.php` 移入 `tests/` 还是删除（§7#6） | 待定 —— 它在仓库根，站点根指 `public/` 时公网不可达，优先级低于已删的 #2 |
| 6 | 本机 `php.ini` 启用 `pdo_sqlite`/`sqlite3`（§7#4） | 待定 —— 属系统配置改动 |
| 7 | AdminWelcome 取舍（§5 第 4 档）：恢复模块，还是连上游带进来的 2 个测试一起删 | **已定并执行 2026-12-10**：不恢复模块、不带测试，`8b32e2c`(#173) 以部分摘取方式落到 `7d0717bc`（43 文件 +632/−94，闸门见 §6）|
| 8 | `66d8c70`(#178) 与 `df77389`(#166) | 阻塞 —— 需等爬虫会话提交 `config/horizon.php`、`routes/console.php`、`app/View/Composers/SiteLayoutComposer.php`、`config/geoflow.php`、`app/Providers/AppServiceProvider.php` |
| 9 | 租户/权限权威模型（§6 Step 2） | 未定 —— 只有走路线 B 才需要现在定 |
| 10 | `git fetch --unshallow origin` 取回上游完整历史（§2） | **已授权并执行 2026-12-10** ⇒ `origin/main` 443 提交、62 分支全部可比，取证结论是“无第 14 项可跟” |
| 11 | 清理 PR #180 的遗留：链接工作树 `D:/wwwroot/GEOFlow-qr-commit`、本地与 `myfork` 上的 `codex/remove-admin-qr-entry`（§2 末节） | 待定 —— `git worktree remove` + `git branch -D` + 远端分支删除都属破坏性操作，需明确授权；`ef60a4d3` 不在 `dev-local` 历史里，删掉后只能从 GitHub 侧找回 |
| 12 | 把 `7d0717bc` 等提交推到 `myfork/dev-local` 备份 | **已授权并执行 2026-12-10**：普通快进 `git push myfork dev-local:dev-local` → `24a4d398..7c4a5f90`，不带标签、不强制。核验 `git ls-remote myfork refs/heads/dev-local` = `7c4a5f90`（与本地一致），`git ls-remote --heads origin` 共 63 个分支且**不含 `dev-local`** ⇒ 上游未被推送过。后续 `7c4a5f90..aac9fe32` 的第二次推送见 #13 前置 |
| 13 | 部署到生产 `geo.jiakeyuan.net` | **已授权并执行 2026-12-18**：你选「全量快进到 `aac9fe3`」+「接受 3–5 分钟维护窗口」。实际 `9e570c1..aac9fe3` FF 35 个提交、6 个增量迁移全部 `Ran`、Vite 产物换成机新构建、三缓存重建 + FPM 优雅 reload，用时 **18 秒**，窗口内**零请求级报错**（`/up` `/` `/ageo/login` `/sitemap.xml` 均 200，登录页已出 `admin-controls.css?v=20261111-1` 与 `gf-admin-controls`，36 条新路由注册） |
| 14 | 本次部署暴露的两条待办 | ① **维护模式实际没生效**：脚本用了 `artisan down --message=…`，Laravel 12 无该选项（`down_flag=NO`），只是停了 `geoflow-queue` 与 crontab 的 `schedule:run`。这次因 18 秒无报错而未受影响，但下次必须用 `php artisan down --retry=300`（提示文案走 `lang` 或 `--render`）。② **生产队列缺 ai-quality 消费者**：systemd `geoflow-queue` 只跑 `--queue=geoflow,default`，而 `geoflow:ai-quality-health` 每分钟检查 `ai-quality`/`ai-quality-backfill` ⇒ 部署前即长期失败（`laravel-2026-12-17.log` 1440 次）。要么补两个 worker 服务，要么在 `GEOFLOW_AI_QUALITY_*_PERCENT=0` 灰度未开期间把这条分钟级检查从调度里摘掉 |

