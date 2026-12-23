# GEOFlow Agent Instructions

Laravel Boost support is installed for this repository.

Before making Laravel, PHP, Tailwind, Horizon, or AI SDK changes, read:

`../../.boost/guidelines.md`

The Boost MCP server is configured in:

`../../.mcp.json`

Tool-specific configuration files are kept at their default discovery paths in the repository root or hidden tool folders.

## “提交”工作流

本项目是开源上游 `yaojingang/GEOFlow` 的**私有二次开发线**，不向上游贡献代码。维护者 2026-12-10 确认：`origin` 只作为**只读的上游来源**（fetch 跟版用），**禁止**向 `origin` 推送任何分支、禁止在上游仓库开 PR、禁止“功能回流”。本节的旧版本要求“推 `codex/` 分支 → 对上游 `main` 开 PR → 合并”，自本条起作废。

本项目维护者明确发出“提交”“提交吧”等执行指令时，默认授权完成以下流程，无需逐步再次确认。讨论规则、引用示例、询问状态时出现这些词，不触发执行；用户当次限定的范围或步骤优先。

1. **确定范围。** 默认提交当前任务完成的改动，以及必要的测试和文档。先检查工作区、暂存区、分支、各远端和相对 `origin/main` 的完整差异。本仓存在多个并行会话共用同一个工作树与索引：**禁止 `git add -A` / `git add .`**，必须按明确文件的 pathspec 提交（`git commit -F <msg文件> -- <路径1> <路径2>`），提交前用 `git diff --cached --name-only` 盘点索引、提交后用 `git show --stat HEAD` 核对文件数与预期一致；保留其他任务的未提交改动与未跟踪文件。只有用户明确要求“全部提交”时才扩大到全部相关改动。
2. **检查与修复。** 使用 `check` 技能，审查本次提交范围，并运行与改动相符的检查。以 `.github/workflows/ci.yml` 的 gate 为本地检查依据（`vendor/bin/pint --test`、`php scripts/export-management-coverage.php --check`、`composer test`）。自动修复本次范围内可明确解决的问题，再验证修复结果。存量红门（与本次无关的上游一致性闸门、他人未提交产物）不要顺手“修绿”，按第 6 条报告。
3. **提交。** 提交到本地开发分支（当前为 `dev-local`），中文提交信息，格式 `feat(模块): 描述` / `fix(模块): 描述` / `docs(模块): 描述`。每次提交前复核 HEAD 与改动范围；并行会话推进了 HEAD 时先只读核验（`git log --oneline -5`、`git log --oneline -- <路径>`），不要为把自己的文件挪进某笔提交而 reset/rebase 他人历史。
4. **推送需要单独授权。** `myfork`（`syj54p/GEOFlow`）是 `dev-local` 的私有备份远端，仅在维护者明确说“推送/备份到 myfork”时执行普通快进推送；禁止强制推送、推送全部Refs、推送上游标签或改写已推送历史。
5. **跟版方向只有一个。** 需要上游修复与新特性时，按 `docs/fork-feature-diff-and-upstream-merge-plan.md` 的路线 cherry-pick 进本地分支，不建 PR、不提 merge request、不改上游仓库。跟版若带回上游对 `docs/agent-config/AGENTS.md` 的修改，**保留本文件的私有版口径**，不要恢复“对上游开 PR 并合并”的流程。
6. **报告。** 最终报告提交哈希、实际跑过的检查与结果、有意省略的检查，以及仍未解决的阻塞。遇到无法安全解决的冲突、权限限制、外部审查要求或必须由维护者决定的问题，说明具体阻塞和已完成步骤。禁止绕过失败检查、禁止把未执行的推送或合并描述为已完成。

“提交”的完成目标是在本地私有分支上形成经过检查的提交。此指令的授权范围到本地提交为止；推送、跟版合并、部署生产、发布版本、数据库操作和对外消息发送仍按用户另行指定的范围执行。

## Distribution Channel Deletion Safety

- Run channel-scoped remote calls and credential/package exports through `DistributionChannelOperationLeaseService` so final deletion can detect in-flight work.
- Lock the distribution channel row before channel writes, task-channel binding changes, queue claims, retries, or immediate distribution actions, and reject work while the channel status is `deleting`.
- Keep final deletion behind the two-step impact review. Recompute and verify the impact fingerprint inside the locked deletion transaction before removing local data.

## Outbound Proxy Safety

- Apply host proxy policy after target validation in `SafeOutboundHttpClient::resolveTarget()` so dynamic SDK calls and fixed requests share the same decision.
- Proxy connections must use the validated numeric target IP while preserving the original Host, TLS SNI, certificate checks and response limits; discard caller overrides and environment proxy bypasses.
- Exact `outbound_private_targets` exceptions remain direct. Test real local proxy handshakes when changing proxy transport or IP pinning.

## Admin Controls and Version Notices

- Load `public/assets/css/admin-controls.css` after page styles in both admin layouts and on the login page. Keep dropdown styling scoped to `.gf-admin-controls`; single-select arrows use a 16px inset and 44px text reserve. Preserve native multi-select/listbox and forced-color behavior.
- Use the shared select arrow instead of adding an overlay chevron. Apply `gf-disclosure` only to ordinary disclosure headings; existing editor traces and custom icon menus keep their own indicators. Account for outer padding in composite controls.
- Software update comparisons and displayed installed versions must use the local version manifest through `geoflow.app_version`. `geoflow.welcome_intro_version` is only an introduction acknowledgement revision. Reuse validated release links from `AdminUpdateMetadataService` and read release date/type from the manifest root.
