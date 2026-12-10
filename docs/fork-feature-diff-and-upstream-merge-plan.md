# GEOFlow 二开特性对照与上游跟版建议（不回流）

> 取证时间：2026-12-09。取证基线：本地分支 `dev-local` HEAD `85d5745`，上游 `origin/main` HEAD `c6be545`，共同祖先 `25e42f0`（2026-10-26）。
> 本文所有数字、文件与行号均为当次命令实测，非估算；执行合并前请按 §6 的配方重新测量。

## 1. 结论速览

- **“合并上游”的方向只有一个：把上游改动拉进这份私有二开线**。维护者已确认**不向原版提 PR、不做功能回流**；`yaojingang/GEOFlow` 是开源上游，只作为修复与新特性的来源。你自己的 `myfork` = `syj54p/GEOFlow` 是 `dev-local` 的备份远端，也不存在“合并 fork”。
- ⚠️ 与本仓库规则冲突的一条（原文可复核，[docs/agent-config/AGENTS.md:15-28](file:///D:/wwwroot/GEOFlow/docs/agent-config/AGENTS.md#L15-L28)）：「提交」工作流第 3 步写的是“核实目标仓库为 `yaojingang/GEOFlow`，通过聚焦的 `codex/` 功能分支提交并推送”，第 4 步“创建或更新目标为 `main` 的 GitHub PR”，第 5 步“检查通过后……再自动合并”，第 28 行还写明“『提交』的完成目标是通过 PR 将改动合入远端 `main`”。**在该条款改掉之前，任何会话听到「提交」都会去碰原版。**改写规则文件属敏感操作，等你明确授权（见 §9#6）。
- 分叉规模：**落后上游 13 个提交，本地领先 24 个提交**；差异 **219 个文件，+31,716 / −1,316**，其中 **22 个 fork 独有的数据库迁移**。
- 真正的合并风险不是文本冲突，而是**两套并行落地的租户/权限层**：上游 #184 + #182 引入 projects / 城市分站 / 四级角色 RBAC / `project_scope_mode` 项目级隔离（`ProjectContextResolver`、`ProjectScopedQueryService`）；fork 引入 `personal_access_tokens.site_id` + `api.tenant` → `ResolveTenant` 中间件（[bootstrap/app.php:98](file:///D:/wwwroot/GEOFlow/bootstrap/app.php#L98)）+ 知识库 K1–K7 隔离。注意 `ResolveCurrentSite` **在共同祖先 `25e42f0` 就已存在**，是双方共用的基线，不是上游新加的对立物。
- 冲突面可控：**双方都改过的文件只有 31 个**（fork 改 219，上游改 350），其余是可自动合入的新增文件。逐个提交的重叠度差异很大：#184 撞 22 个文件，而 #170/#165/#175/#176 **各撞 0 个**（见 §6 路线 A）。
- fork HEAD 上已有 **3 个上游一致性闸门是红的**（见 §7），合并前要先清障，否则冲突和存量故障会混在一起无法归因。

## 2. 仓库与版本事实

| 项 | 值 | 取证命令 |
| --- | --- | --- |
| 上游远端 | `origin` → https://github.com/yaojingang/GEOFlow.git | `git remote -v` |
| 备份远端 | `myfork` → https://github.com/syj54p/GEOFlow.git | `git remote -v` |
| 本地分支 | `dev-local` @ `85d5745`（2026-11-09） | `git log --oneline -1` |
| 上游分支 | `origin/main` @ `c6be545`（2026-12-02） | `git log --oneline -1 origin/main` |
| 落后 / 领先 | 13 / 24 | `git rev-list --left-right --count origin/main...dev-local` |
| 差异 | 219 files, +31,716 / −1,316 | `git diff --shortstat $(git merge-base …) dev-local` |
| fork 独有迁移 | 22 个 | `git diff --diff-filter=A -- database/migrations` |
| 版本号 | fork `version.json` = **3.2.0-beta.2**；上游 = **3.2.1** | `git show <ref>:version.json` |
| 本地 `v3.2.1` 标签 | 指向**上游提交** `4bac61b`，不是 fork 自己的发布点 | `git tag -v v3.2.1` |

> 版本号这条要单独注意：fork 的 `version.json` 还停在 3.2.0-beta.2，而上游 `4bac61b` 已“准备 3.2.1 生产安装与升级”。站点自带更新中心会读 `version.json`/归档 URL，**不跟版就等于把上游的安装/升级修复挡在门外**。

## 3. 二开新增特性（fork 独有，上游没有对应实现）

| 特性模块 | 后台入口 | 关键代码 | 独有迁移 |
| --- | --- | --- | --- |
| GEO 诊断（四维度评分 + 建议引擎） | 数据中心 → GEO 诊断 | `app/Services/GeoFlow/GeoDiagnosis/GeoDiagnosisOrchestrator.php`、`GeoDiagnosisScorer.php`、`GeoDiagnosisRecommendationEngine.php`、`AuthorityScorer.php`；诊断项 `app/Services/GeoFlow/GeoDiagnosis/Checkers/`（16 个 Checker，共同祖先里该目录为空 ⇒ 全部是 fork 新增，其中 15 个已提交、`ContentSamenessDiagnosisChecker.php` 仅在工作区未提交） | `2026_11_02_000001_create_geo_diagnosis_runs_table`、`_000002_create_geo_diagnosis_settings_table`、`2026_11_02_000002_add_site_id_to_geo_diagnosis_runs_table`、`2026_11_09_000001_add_authority_scores_to_geo_diagnosis_runs_table` |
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
| 多租户/知识库隔离（K1–K7、Phase 1–8） | 站点筛选选择器 | `ced37ed`/`26c1b24`/`9175d71`（`api.tenant` 中间件、检索链路 `visibleTo` 防线）、`700a543`（Admin 站点筛选）、`f3cdbde`（品牌监测数据错标修复） | `2026_11_07_000001_add_site_id_to_personal_access_tokens_table`、`2026_11_08_000001_add_site_id_to_knowledge_bases_table` |

另有 **1 个内容重复度检测**（`app/Services/GeoFlow/ContentSamenessChecker.php`、`ContentSamenessDiagnosisChecker.php`）**只存在于当前工作区、尚未提交**（和爬虫监控 WIP 混在一起），不在上面的统计口径内。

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
| **fork 删除、上游仍在用** | `app/Services/Admin/AdminWelcomeModalService.php`、`app/Support/AdminWelcome/{intro_copy,update_welcome_copy}.php`、`tests/Unit/AdminWelcomeIntroCopyTest.php`（`a081fbb` 移除了 AdminWelcome 弹窗模块，路径都在 `app/Services/Admin/` 下，不是 `app/Services/AdminWelcome/`）。上游另外还新增了 `tests/Feature/AdminWelcomeModalTest.php`、`tests/Unit/AdminWelcomeUpdateCopyTest.php`，fork 侧从未有过，合并时会一起带进来 | 要么恢复模块，要么把上游这几个 AdminWelcome 测试一并删除，二选一并写进提交说明 |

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
> `c6be545`(#182) 是路线 A 的**例外，不能单独摘**：它把 `Admin::canUseApiTokens()` 改成 `$this->adminRole()->supportsApiTokens() && ! $this->usesAssignedProjectScope()`，而 `usesAssignedProjectScope()` 是 #184 引入、fork 侧根本不存在的方法（`git grep -c usesAssignedProjectScope dev-local -- app` 为空）。单独 cherry-pick 会让每次 `canUseApiTokens()` 调用抛 `Call to undefined method`，直接打断 API 令牌路径。若只要安全收益，就照 fork 自己的 `85d5745` 思路补归属校验，把 #182 整条留给路线 B。`df77389`(#166 出站代理) 也不算“零冲突”：撞 `.env.example`、`app/Providers/AppServiceProvider.php`、`config/geoflow.php` 三处（后两个在 §5 的硬冲突档），且它还会顺手改 `docs/agent-config/AGENTS.md` —— 摘之前先决定 §9#6 的规则改写。
>
> 每摘一个提交都要跑 §6 Step 0 的闸门；`composer.lock` 相关的 #168/#169 需要在干净树重跑 `composer update` 目标包，别手改锁文件。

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
4. 处理 AdminWelcome 删除项（恢复模块或删测试）。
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
| 5 | **`public/info.php` 是 `<?php phpinfo();` 且已入库** | `git ls-files` 命中，文件由 fork 新增 | 生产可达即泄露 PHP 版本/路径/环境变量。**建议删除并加部署检查**；删除文件属破坏性操作，等你确认后执行 |
| 6 | 根目录遗留调试脚本 | `test-skill-integration.php`（已入库，用法写在文件头注释） | 建议移入 `tests/` 或删除（同上，需确认） |
| 7 | 新模块视图基本是硬编码中文 | 例：`resources/views/admin/geo-verification-reports/show.blade.php:12` “GEO 验证报告详情”、`:53` “报告摘要”、`:133` “优化建议”、`:157` “完整报告”、`:174` “元数据”；`app/Services/GeoFlow/GeoVerificationReport/GeoVerificationReportService.php:456` 报告 HTML 内 “GEO 验证报告”、`:441` 评分等级 “优秀/良好/及格/需改进” | 与上游 7 语种约定不一致。合并后统一补 `lang/*/…`；本次只补了**导航与页面标题**的 i18n（见 §8） |
| 8 | 版本落后且标签语义混乱 | fork `version.json` = 3.2.0-beta.2，上游 = 3.2.1；本地 `v3.2.1` 标签指向上游提交 `4bac61b` | 跟版后给 fork 自己的发布打独立标签（如 `v3.2.1-geo.1`），别复用上游标签名 |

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

**没做（等你定）**：§7 的 8 项存量问题、页脚取舍、`public/info.php` 删除、新模块视图的完整 i18n 重写、以及任何提交/推送 —— 按项目规则，`提交` 需要你的明确指令；且已确认**不向原版推送**。

## 9. 待你拍板

1. 跟版路线选 §6 的 A / B / C 哪一个。**默认按 A 执行**（只摘 4 个零冲突提交 + #168/#169/#171/#178/#167，不碰 #182/#184），你点头我就开分支逐个摘并跑闸门。
2. 页脚：恢复上游 6 个外链，还是保留精简版并改测试（§7#1）。
3. 是否授权删除 `public/info.php` 与根目录 `test-skill-integration.php`（§7#5、#6）。
4. 本机是否启用 `pdo_sqlite`/`sqlite3` 扩展（属 `php.ini` 改动，§7#4）。
5. 租户/权限权威模型（§6 Step 2）—— 只有选路线 B 才需要现在定；选 A 可以先不定。
6. 是否授权改写 `docs/agent-config/AGENTS.md` 的「提交」条款：把「对上游 `main` 开 PR 并合并」改成「只提交到私有分支 / `myfork`」。**不改的话，下次你说「提交」，我仍会按原规则去碰原版。**（注意上游 #166 `df77389` 自己也改了这个文件，跟版时会带回上游版本。）
