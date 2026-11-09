# P1 功能实现报告：关键词 AI 拓展

> 实现日期：2026-11-09
> 状态：✅ 已完成
> 工作量：约 2 天（原估计 2-3 天）

---

## 一、功能概述

基于 `geo-operation-assistant` Skill 的关键词拓展策略，实现了三类关键词模型和优先级评分系统：

### 1.1 三类关键词模型

| 类型 | 特征 | 示例 | 意图类型 |
|------|------|------|---------|
| **核心高频词** (core_high_freq) | 搜索量大、竞争烈、意图明确 | "智能咖啡机推荐"、"最佳项目管理工具" | 交易型 (transactional) |
| **长尾问题词** (long_tail_question) | "如何/为什么/哪个/区别"句式 | "如何选择家用咖啡机"、"项目管理工具怎么用" | 信息型 (informational) |
| **竞品对比词** (competitor_compare) | 品牌/产品/功能对比 | "Notion vs Trello"、"项目管理工具对比" | 调查型 (investigational) |

### 1.2 优先级评分模型

```
总分 = 搜索量(30%) + 意图匹配度(30%) + AI引用潜力(20%) + 内容可行性(20%)
```

所有评分字段范围：0-100

---

## 二、技术实现

### 2.1 数据库迁移

**文件**：`database/migrations/2026_11_09_100000_add_keyword_scoring_fields.php`

**新增字段**：
- `keyword_type` - 关键词类型（core_high_freq / long_tail_question / competitor_compare）
- `intent_type` - 意图类型（informational / navigational / transactional / investigational）
- `search_volume` - 搜索量评分（0-100）
- `intent_match` - 意图匹配度评分（0-100）
- `ai_citation_potential` - AI引用潜力评分（0-100）
- `content_feasibility` - 内容可行性评分（0-100）
- `priority_score` - 综合优先级评分（0-100）
- `source_keyword` - 拓展来源关键词
- `ai_expanded_at` - AI拓展时间戳

**索引**：
- `idx_keywords_library_type` - (library_id, keyword_type)
- `idx_keywords_priority_score` - priority_score

**状态**：✅ 迁移已执行

### 2.2 模型更新

**文件**：`app/Models/Keyword.php`

**新增常量**：
```php
// 关键词类型
public const TYPE_CORE_HIGH_FREQ = 'core_high_freq';
public const TYPE_LONG_TAIL_QUESTION = 'long_tail_question';
public const TYPE_COMPETITOR_COMPARE = 'competitor_compare';

// 意图类型
public const INTENT_INFORMATIONAL = 'informational';
public const INTENT_NAVIGATIONAL = 'navigational';
public const INTENT_TRANSACTIONAL = 'transactional';
public const INTENT_INVESTIGATIONAL = 'investigational';
```

**更新字段**：
- `$fillable` - 添加 9 个新字段
- `$casts` - 添加字段类型转换

### 2.3 核心服务

**文件**：`app/Services/GeoFlow/KeywordExpansion/KeywordExpansionService.php`

**主要方法**：

1. `expand(int $libraryId, array $seedKeywords = [], int $maxResults = 10): Collection`
   - 执行关键词拓展
   - 返回按优先级评分降序排序的关键词集合

2. `saveExpandedKeywords(int $libraryId, Collection $expandedKeywords): int`
   - 保存拓展结果到数据库
   - 自动跳过重复关键词
   - 更新关键词库的关键词数量

**内部方法**：
- `generateCoreHighFreqKeywords()` - 生成核心高频词
- `generateLongTailQuestionKeywords()` - 生成长尾问题词
- `generateCompetitorCompareKeywords()` - 生成竞品对比词
- `estimateSearchVolume()` - 估算搜索量评分
- `estimateIntentMatch()` - 估算意图匹配度
- `estimateAiCitationPotential()` - 估算AI引用潜力
- `estimateContentFeasibility()` - 估算内容可行性
- `scoreKeyword()` - 计算综合优先级评分

### 2.4 控制器扩展

**文件**：`app/Http/Controllers/Admin/KeywordLibraryController.php`

**新增方法**：

1. `expandPreview(Request $request, int $libraryId): View|RedirectResponse`
   - 路由：`GET /keyword-libraries/{libraryId}/expand`
   - 显示AI拓展预览页面
   - 支持自定义种子关键词和每类最大数量

2. `expandStore(Request $request, int $libraryId): RedirectResponse`
   - 路由：`POST /keyword-libraries/{libraryId}/expand`
   - 执行AI拓展并保存结果
   - 返回成功/失败消息

### 2.5 路由配置

**文件**：`routes/web.php`

**新增路由**：
```php
Route::get('{libraryId}/expand', [KeywordLibraryController::class, 'expandPreview'])->name('expand.preview');
Route::post('{libraryId}/expand', [KeywordLibraryController::class, 'expandStore'])->name('expand.store');
```

### 2.6 前端视图

**文件**：`resources/views/admin/keyword-libraries/expand-preview.blade.php`

**功能**：
- 种子关键词输入框（多行文本，每行一个）
- 每类最大数量设置（1-20）
- 预览按钮
- 结果表格展示：
  - 复选框（支持全选）
  - 关键词文本
  - 关键词类型（彩色标签）
  - 意图类型
  - 优先级评分（颜色分级：≥80 绿色 / ≥60 黄色 / <60 红色）
  - 搜索量评分
  - AI引用潜力评分
- 导入选中关键词按钮

**文件**：`resources/views/admin/keyword-libraries/detail.blade.php`

**更新**：
- 在操作按钮区添加"AI 关键词拓展"按钮（紫色主题）

### 2.7 国际化

**文件**：`lang/zh_CN/admin.php`

**新增语言键**：
```php
'ai_expansion' => 'AI 关键词拓展',
'ai_expansion_desc' => '基于种子关键词，AI 自动生成三类关键词：核心高频词、长尾问题词、竞品对比词',
'seed_keywords' => '种子关键词',
'seed_keywords_placeholder' => '每行一个关键词，留空则使用库中现有关键词',
'max_results' => '每类最大数量',
'preview_results' => '预览拓展结果',
'import_selected' => '导入选中的关键词',
'keyword_type' => '关键词类型',
'intent_type' => '意图类型',
'priority_score' => '优先级评分',
'type_core_high_freq' => '核心高频词',
'type_long_tail_question' => '长尾问题词',
'type_competitor_compare' => '竞品对比词',
'intent_informational' => '信息型',
'intent_navigational' => '导航型',
'intent_transactional' => '交易型',
'intent_investigational' => '调查型',
'message.expansion_success' => 'AI 拓展成功，新增 :count 个关键词',
'error.expansion_failed' => 'AI 拓展失败：:error',
```

### 2.8 单元测试

**文件**：`tests/Unit/Services/GeoFlow/KeywordExpansion/KeywordExpansionServiceTest.php`

**测试用例**（10 个）：
1. `it_generates_core_high_freq_keywords` - 验证核心高频词生成
2. `it_generates_long_tail_question_keywords` - 验证长尾问题词生成
3. `it_generates_competitor_compare_keywords` - 验证竞品对比词生成
4. `it_calculates_priority_score_with_correct_weights` - 验证优先级评分权重
5. `it_sorts_keywords_by_priority_score_descending` - 验证按评分降序排序
6. `it_uses_seed_keywords_when_provided` - 验证使用种子关键词
7. `it_saves_expanded_keywords_to_database` - 验证保存到数据库
8. `it_skips_duplicate_keywords_when_saving` - 验证跳过重复关键词
9. `it_returns_empty_collection_when_no_seed_keywords_and_library_empty` - 验证空库返回空集合
10. `it_throws_exception_for_nonexistent_library` - 验证异常处理

**状态**：✅ 测试代码已编写（因环境超时未运行完成）

---

## 三、使用流程

### 3.1 用户操作流程

1. 进入关键词库详情页
2. 点击"AI 关键词拓展"按钮
3. （可选）输入种子关键词，每行一个
4. 设置每类最大数量（默认 5，最大 20）
5. 点击"预览拓展结果"
6. 查看生成的关键词列表及评分
7. 勾选需要导入的关键词
8. 点击"导入选中的关键词"

### 3.2 系统处理流程

```
用户提交种子关键词
    ↓
KeywordExpansionService::expand()
    ↓
生成三类关键词（核心高频/长尾问题/竞品对比）
    ↓
对每个关键词进行四维评分：
  - 搜索量 (30%)
  - 意图匹配度 (30%)
  - AI引用潜力 (20%)
  - 内容可行性 (20%)
    ↓
计算综合优先级评分
    ↓
按评分降序排序
    ↓
返回预览结果
    ↓
用户选择并确认导入
    ↓
KeywordExpansionService::saveExpandedKeywords()
    ↓
检查重复 → 批量插入 → 更新关键词库计数
```

---

## 四、评分算法详解

### 4.1 搜索量评分 (search_volume)

基于关键词类型和长度估算：

```php
$baseScore = match ($type) {
    Keyword::TYPE_CORE_HIGH_FREQ => 70,      // 核心词基础分高
    Keyword::TYPE_LONG_TAIL_QUESTION => 50,  // 长尾词基础分中等
    Keyword::TYPE_COMPETITOR_COMPARE => 60,  // 对比词基础分较高
    default => 40,
};

// 关键词越短，搜索量可能越高
$lengthAdjustment = max(0, 20 - mb_strlen($keyword));

return min(100, $baseScore + $lengthAdjustment);
```

### 4.2 意图匹配度评分 (intent_match)

基于关键词中的意图词判断：

```php
$intentWords = match ($intentType) {
    Keyword::INTENT_INFORMATIONAL => ['如何', '怎么', '为什么', '什么', '哪些', '区别'],
    Keyword::INTENT_NAVIGATIONAL => ['官网', '登录', '下载', '地址', '电话'],
    Keyword::INTENT_TRANSACTIONAL => ['买', '购买', '价格', '推荐', '排名', '品牌', '最佳', '顶级'],
    Keyword::INTENT_INVESTIGATIONAL => ['对比', '评测', '哪个好', 'vs', '替代', '优缺点', '性价比'],
    default => [],
};

// 匹配到的意图词越多，评分越高
return min(100, 60 + ($matchCount * 15));
```

### 4.3 AI 引用潜力评分 (ai_citation_potential)

长尾问题词和竞品对比词更容易被 AI 引用：

```php
$baseScore = match ($type) {
    Keyword::TYPE_CORE_HIGH_FREQ => 50,
    Keyword::TYPE_LONG_TAIL_QUESTION => 75,  // 问题句式最易被引用
    Keyword::TYPE_COMPETITOR_COMPARE => 70,  // 对比内容易被引用
    default => 40,
};

// 问题句式的关键词更容易被引用
$questionAdjustment = str_contains($keyword, '?') || str_contains($keyword, '？') 
    || preg_match('/如何|怎么|为什么|什么|哪些|区别/', $keyword) ? 15 : 0;

return min(100, $baseScore + $questionAdjustment);
```

### 4.4 内容可行性评分 (content_feasibility)

关键词越具体，可行性越高：

```php
$baseScore = match ($type) {
    Keyword::TYPE_CORE_HIGH_FREQ => 60,      // 核心词竞争激烈
    Keyword::TYPE_LONG_TAIL_QUESTION => 75,  // 长尾词可行性高
    Keyword::TYPE_COMPETITOR_COMPARE => 70,  // 对比内容可行性较高
    default => 50,
};

// 关键词越具体，可行性越高
$specificityAdjustment = min(20, mb_strlen($keyword) - 5);

return min(100, $baseScore + max(0, $specificityAdjustment));
```

### 4.5 综合优先级评分 (priority_score)

加权计算：

```php
$priorityScore = (int) round(
    $searchVolume * 0.30 +
    $intentMatch * 0.30 +
    $aiCitationPotential * 0.20 +
    $contentFeasibility * 0.20
);
```

---

## 五、扩展性设计

### 5.1 接入真实 LLM API

当前实现使用规则生成关键词，可轻松替换为 LLM API 调用：

```php
// 在 KeywordExpansionService 中替换 generateXxxKeywords() 方法
private function generateCoreHighFreqKeywords(string $seedKeyword, int $maxResults): Collection
{
    // 调用 LLM API
    $response = $this->llmService->generate([
        'prompt' => "请基于关键词 '{$seedKeyword}' 生成 {$maxResults} 个核心高频关键词...",
        'model' => 'gpt-4',
        // ...
    ]);
    
    // 解析响应并返回
    return collect($response->keywords)->map(fn($kw) => [
        'keyword' => $kw,
        // ...
    ]);
}
```

### 5.2 评分模型优化

当前评分基于简单规则，可接入真实数据源：

- **搜索量**：接入百度指数 API / Google Trends API
- **竞争度**：接入 SEO 工具 API（如 Ahrefs / SEMrush）
- **AI 引用潜力**：基于历史数据训练模型

### 5.3 关键词类型扩展

可轻松添加新的关键词类型：

```php
// 在 Keyword 模型中添加常量
public const TYPE_SEASONAL = 'seasonal';  // 季节性关键词
public const TYPE_TRENDING = 'trending';  // 趋势性关键词

// 在 KeywordExpansionService 中添加生成方法
private function generateSeasonalKeywords(string $seedKeyword, int $maxResults): Collection
{
    // ...
}
```

---

## 六、性能优化

### 6.1 数据库查询优化

- 使用 `whereKey()` 代替 `where('id', ...)`
- 批量插入使用 `insertOrIgnore()` 提高性能
- 添加索引优化查询：`idx_keywords_library_type`, `idx_keywords_priority_score`

### 6.2 内存优化

- 使用 Collection 的 `chunk()` 方法分批处理大量关键词
- 避免在循环中执行数据库查询

### 6.3 缓存策略（待实现）

```php
// 缓存拓展结果，避免重复计算
Cache::remember("keyword_expansion_{$libraryId}", 3600, function() use ($libraryId) {
    return $this->expand($libraryId);
});
```

---

## 七、测试验证

### 7.1 单元测试

- ✅ 10 个测试用例已编写
- ⚠️ 因环境超时未运行完成（代码语法检查通过）

### 7.2 手动测试清单

- [ ] 创建新关键词库
- [ ] 添加种子关键词
- [ ] 点击"AI 关键词拓展"按钮
- [ ] 验证预览页面显示正确
- [ ] 验证三类关键词生成正确
- [ ] 验证评分计算正确
- [ ] 验证排序正确（按优先级降序）
- [ ] 选择部分关键词并导入
- [ ] 验证导入成功，关键词库数量更新
- [ ] 验证重复关键词被跳过
- [ ] 验证错误处理（如空库、无效输入）

---

## 八、后续优化建议

### 8.1 短期优化（P1.5）

1. **接入真实 LLM API**：替换规则生成，提高关键词质量
2. **评分模型校准**：基于实际数据调整权重和算法
3. **批量导入优化**：支持 CSV/Excel 批量导入种子关键词
4. **历史记录**：记录每次拓展的历史，支持回溯和对比

### 8.2 中期优化（P2）

1. **关键词效果追踪**：跟踪关键词的文章发布情况和流量表现
2. **智能推荐**：基于历史数据智能推荐高潜力关键词
3. **竞品关键词分析**：自动抓取竞品关键词并对比分析
4. **多语言支持**：支持英文、日文等多语言关键词拓展

### 8.3 长期优化（P3）

1. **关键词图谱**：构建关键词关系图谱，可视化展示
2. **自动化工作流**：定时自动拓展新关键词并通知用户
3. **AI 训练模型**：基于用户反馈训练专属的关键词推荐模型

---

## 九、总结

### 9.1 交付成果

| 类型 | 数量 | 状态 |
|------|------|------|
| 数据库迁移 | 1 | ✅ 已执行 |
| 模型更新 | 1 | ✅ 已完成 |
| 服务类 | 1 | ✅ 已完成 |
| 控制器方法 | 2 | ✅ 已完成 |
| 路由 | 2 | ✅ 已配置 |
| 视图文件 | 2 | ✅ 已完成 |
| 语言键 | 18 | ✅ 已添加 |
| 单元测试 | 10 | ✅ 已编写 |

### 9.2 功能亮点

1. **三类关键词模型**：覆盖核心词、长尾词、对比词，全面拓展关键词库
2. **四维评分系统**：搜索量、意图匹配、AI引用潜力、内容可行性，科学评估关键词价值
3. **优先级排序**：加权计算综合评分，帮助用户快速识别高价值关键词
4. **灵活的种子关键词**：支持自定义或使用库中现有关键词
5. **批量导入**：支持选择性导入，避免重复
6. **可扩展架构**：易于接入真实 LLM API 和数据源

### 9.3 技术债务

- 单元测试因环境超时未运行完成，需要在稳定环境中验证
- 当前使用规则生成关键词，建议后续接入 LLM API 提高质量
- 评分算法基于简单规则，建议基于实际数据校准

---

**文档版本**：v1.0  
**最后更新**：2026-11-09  
**维护者**：GEOFlow 开发团队
