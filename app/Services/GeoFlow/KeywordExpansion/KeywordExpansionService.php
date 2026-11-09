<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\KeywordExpansion;

use App\Models\Keyword;
use App\Models\KeywordLibrary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * 关键词 AI 拓展服务
 * 
 * 基于三类关键词模型进行拓展：
 * 1. 核心高频词 (core_high_freq) - 搜索量大、竞争烈、意图明确
 * 2. 长尾问题词 (long_tail_question) - "如何/为什么/哪个/区别"句式
 * 3. 竞品对比词 (competitor_compare) - 品牌/产品/功能对比
 * 
 * 优先级评分模型：
 * 总分 = 搜索量(30%) + 意图匹配度(30%) + AI引用潜力(20%) + 内容可行性(20%)
 */
class KeywordExpansionService
{
    // 评分权重
    private const WEIGHT_SEARCH_VOLUME = 0.30;
    private const WEIGHT_INTENT_MATCH = 0.30;
    private const WEIGHT_AI_CITATION_POTENTIAL = 0.20;
    private const WEIGHT_CONTENT_FEASIBILITY = 0.20;

    /**
     * 为关键词库执行 AI 拓展
     *
     * @param int $libraryId 关键词库 ID
     * @param array<string> $seedKeywords 种子关键词（可选，默认使用库中现有关键词）
     * @param int $maxResults 每种类型最大拓展数量
     * @return Collection<int, array{keyword: string, keyword_type: string, intent_type: string, search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int, priority_score: int, source_keyword: string}>
     */
    public function expand(int $libraryId, array $seedKeywords = [], int $maxResults = 10): Collection
    {
        $library = KeywordLibrary::query()->find($libraryId);
        if (! $library) {
            throw new \InvalidArgumentException("Keyword library {$libraryId} not found");
        }

        // 如果没有提供种子关键词，使用库中现有关键词
        if (empty($seedKeywords)) {
            $seedKeywords = Keyword::query()
                ->where('library_id', $libraryId)
                ->limit(20)
                ->pluck('keyword')
                ->all();
        }

        if (empty($seedKeywords)) {
            return collect();
        }

        $expandedKeywords = collect();

        foreach ($seedKeywords as $seedKeyword) {
            // 生成三类关键词
            $coreKeywords = $this->generateCoreHighFreqKeywords($seedKeyword, $maxResults);
            $longTailKeywords = $this->generateLongTailQuestionKeywords($seedKeyword, $maxResults);
            $competitorKeywords = $this->generateCompetitorCompareKeywords($seedKeyword, $maxResults);

            // 合并并评分
            $allKeywords = $coreKeywords->merge($longTailKeywords)->merge($competitorKeywords);
            
            foreach ($allKeywords as $keywordData) {
                $scoredKeyword = $this->scoreKeyword($keywordData);
                $expandedKeywords->push($scoredKeyword);
            }
        }

        // 按优先级评分降序排序
        return $expandedKeywords->sortByDesc('priority_score')->values();
    }

    /**
     * 生成核心高频词
     *
     * @param string $seedKeyword 种子关键词
     * @param int $maxResults 最大数量
     * @return Collection<int, array{keyword: string, keyword_type: string, intent_type: string, search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int, source_keyword: string}>
     */
    private function generateCoreHighFreqKeywords(string $seedKeyword, int $maxResults): Collection
    {
        // 核心高频词特征：简短、直接、搜索量大
        // 这里使用规则生成，实际可以接入 LLM API
        $patterns = [
            $seedKeyword,
            $seedKeyword . '推荐',
            $seedKeyword . '排名',
            $seedKeyword . '品牌',
            '最佳' . $seedKeyword,
            '顶级' . $seedKeyword,
            $seedKeyword . '排行榜',
            $seedKeyword . '哪个好',
        ];

        return collect($patterns)
            ->take($maxResults)
            ->map(fn (string $keyword) => [
                'keyword' => $keyword,
                'keyword_type' => Keyword::TYPE_CORE_HIGH_FREQ,
                'intent_type' => Keyword::INTENT_TRANSACTIONAL,
                'search_volume' => $this->estimateSearchVolume($keyword, Keyword::TYPE_CORE_HIGH_FREQ),
                'intent_match' => $this->estimateIntentMatch($keyword, Keyword::INTENT_TRANSACTIONAL),
                'ai_citation_potential' => $this->estimateAiCitationPotential($keyword, Keyword::TYPE_CORE_HIGH_FREQ),
                'content_feasibility' => $this->estimateContentFeasibility($keyword, Keyword::TYPE_CORE_HIGH_FREQ),
                'source_keyword' => $seedKeyword,
            ]);
    }

    /**
     * 生成长尾问题词
     *
     * @param string $seedKeyword 种子关键词
     * @param int $maxResults 最大数量
     * @return Collection<int, array{keyword: string, keyword_type: string, intent_type: string, search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int, source_keyword: string}>
     */
    private function generateLongTailQuestionKeywords(string $seedKeyword, int $maxResults): Collection
    {
        // 长尾问题词特征：疑问句式、信息型意图
        $patterns = [
            '如何选择' . $seedKeyword,
            $seedKeyword . '怎么用',
            $seedKeyword . '和' . $seedKeyword . '的区别',
            '为什么' . $seedKeyword . '这么贵',
            $seedKeyword . '适合什么人',
            '如何判断' . $seedKeyword . '好坏',
            $seedKeyword . '使用技巧',
            $seedKeyword . '常见问题',
            '买' . $seedKeyword . '需要注意什么',
            $seedKeyword . '保养方法',
        ];

        return collect($patterns)
            ->take($maxResults)
            ->map(fn (string $keyword) => [
                'keyword' => $keyword,
                'keyword_type' => Keyword::TYPE_LONG_TAIL_QUESTION,
                'intent_type' => Keyword::INTENT_INFORMATIONAL,
                'search_volume' => $this->estimateSearchVolume($keyword, Keyword::TYPE_LONG_TAIL_QUESTION),
                'intent_match' => $this->estimateIntentMatch($keyword, Keyword::INTENT_INFORMATIONAL),
                'ai_citation_potential' => $this->estimateAiCitationPotential($keyword, Keyword::TYPE_LONG_TAIL_QUESTION),
                'content_feasibility' => $this->estimateContentFeasibility($keyword, Keyword::TYPE_LONG_TAIL_QUESTION),
                'source_keyword' => $seedKeyword,
            ]);
    }

    /**
     * 生成竞品对比词
     *
     * @param string $seedKeyword 种子关键词
     * @param int $maxResults 最大数量
     * @return Collection<int, array{keyword: string, keyword_type: string, intent_type: string, search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int, source_keyword: string}>
     */
    private function generateCompetitorCompareKeywords(string $seedKeyword, int $maxResults): Collection
    {
        // 竞品对比词特征：包含对比意图
        $patterns = [
            $seedKeyword . '对比',
            $seedKeyword . '评测',
            $seedKeyword . '哪个好',
            $seedKeyword . ' vs ',
            $seedKeyword . '替代品',
            '类似' . $seedKeyword . '的产品',
            $seedKeyword . '优缺点',
            $seedKeyword . '性价比',
        ];

        return collect($patterns)
            ->take($maxResults)
            ->map(fn (string $keyword) => [
                'keyword' => $keyword,
                'keyword_type' => Keyword::TYPE_COMPETITOR_COMPARE,
                'intent_type' => Keyword::INTENT_INVESTIGATIONAL,
                'search_volume' => $this->estimateSearchVolume($keyword, Keyword::TYPE_COMPETITOR_COMPARE),
                'intent_match' => $this->estimateIntentMatch($keyword, Keyword::INTENT_INVESTIGATIONAL),
                'ai_citation_potential' => $this->estimateAiCitationPotential($keyword, Keyword::TYPE_COMPETITOR_COMPARE),
                'content_feasibility' => $this->estimateContentFeasibility($keyword, Keyword::TYPE_COMPETITOR_COMPARE),
                'source_keyword' => $seedKeyword,
            ]);
    }

    /**
     * 估算搜索量评分（0-100）
     */
    private function estimateSearchVolume(string $keyword, string $type): int
    {
        // 基于关键词类型和长度估算
        $baseScore = match ($type) {
            Keyword::TYPE_CORE_HIGH_FREQ => 70,
            Keyword::TYPE_LONG_TAIL_QUESTION => 50,
            Keyword::TYPE_COMPETITOR_COMPARE => 60,
            default => 40,
        };

        // 关键词越短，搜索量可能越高
        $lengthAdjustment = max(0, 20 - mb_strlen($keyword));
        
        return min(100, $baseScore + $lengthAdjustment);
    }

    /**
     * 估算意图匹配度评分（0-100）
     */
    private function estimateIntentMatch(string $keyword, string $intentType): int
    {
        // 基于关键词中的意图词判断
        $intentWords = match ($intentType) {
            Keyword::INTENT_INFORMATIONAL => ['如何', '怎么', '为什么', '什么', '哪些', '区别'],
            Keyword::INTENT_NAVIGATIONAL => ['官网', '登录', '下载', '地址', '电话'],
            Keyword::INTENT_TRANSACTIONAL => ['买', '购买', '价格', '推荐', '排名', '品牌', '最佳', '顶级'],
            Keyword::INTENT_INVESTIGATIONAL => ['对比', '评测', '哪个好', 'vs', '替代', '优缺点', '性价比'],
            default => [],
        };

        $matchCount = 0;
        foreach ($intentWords as $word) {
            if (str_contains($keyword, $word)) {
                $matchCount++;
            }
        }

        // 匹配到的意图词越多，评分越高
        return min(100, 60 + ($matchCount * 15));
    }

    /**
     * 估算 AI 引用潜力评分（0-100）
     */
    private function estimateAiCitationPotential(string $keyword, string $type): int
    {
        // 长尾问题词和竞品对比词更容易被 AI 引用
        $baseScore = match ($type) {
            Keyword::TYPE_CORE_HIGH_FREQ => 50,
            Keyword::TYPE_LONG_TAIL_QUESTION => 75,
            Keyword::TYPE_COMPETITOR_COMPARE => 70,
            default => 40,
        };

        // 问题句式的关键词更容易被引用
        $questionAdjustment = str_contains($keyword, '?') || str_contains($keyword, '？') 
            || preg_match('/如何|怎么|为什么|什么|哪些|区别/', $keyword) ? 15 : 0;

        return min(100, $baseScore + $questionAdjustment);
    }

    /**
     * 估算内容可行性评分（0-100）
     */
    private function estimateContentFeasibility(string $keyword, string $type): int
    {
        // 核心高频词竞争激烈但可行性高，长尾词可行性中等
        $baseScore = match ($type) {
            Keyword::TYPE_CORE_HIGH_FREQ => 60,
            Keyword::TYPE_LONG_TAIL_QUESTION => 75,
            Keyword::TYPE_COMPETITOR_COMPARE => 70,
            default => 50,
        };

        // 关键词越具体，可行性越高
        $specificityAdjustment = min(20, mb_strlen($keyword) - 5);

        return min(100, $baseScore + max(0, $specificityAdjustment));
    }

    /**
     * 计算综合优先级评分
     *
     * @param array{search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int} $keywordData
     * @return array{search_volume: int, intent_match: int, ai_citation_potential: int, content_feasibility: int, priority_score: int}
     */
    private function scoreKeyword(array $keywordData): array
    {
        $priorityScore = (int) round(
            $keywordData['search_volume'] * self::WEIGHT_SEARCH_VOLUME +
            $keywordData['intent_match'] * self::WEIGHT_INTENT_MATCH +
            $keywordData['ai_citation_potential'] * self::WEIGHT_AI_CITATION_POTENTIAL +
            $keywordData['content_feasibility'] * self::WEIGHT_CONTENT_FEASIBILITY
        );

        $keywordData['priority_score'] = $priorityScore;

        return $keywordData;
    }

    /**
     * 将拓展结果保存到关键词库
     *
     * @param int $libraryId 关键词库 ID
     * @param Collection<int, array<string, mixed>> $expandedKeywords 拓展的关键词集合
     * @return int 成功导入的数量
     */
    public function saveExpandedKeywords(int $libraryId, Collection $expandedKeywords): int
    {
        $importedCount = 0;

        foreach ($expandedKeywords as $keywordData) {
            // 检查是否已存在
            $exists = Keyword::query()
                ->where('library_id', $libraryId)
                ->where('keyword', $keywordData['keyword'])
                ->exists();

            if ($exists) {
                continue;
            }

            // 创建新关键词
            Keyword::query()->create([
                'library_id' => $libraryId,
                'keyword' => $keywordData['keyword'],
                'keyword_type' => $keywordData['keyword_type'],
                'intent_type' => $keywordData['intent_type'],
                'search_volume' => $keywordData['search_volume'],
                'intent_match' => $keywordData['intent_match'],
                'ai_citation_potential' => $keywordData['ai_citation_potential'],
                'content_feasibility' => $keywordData['content_feasibility'],
                'priority_score' => $keywordData['priority_score'],
                'source_keyword' => $keywordData['source_keyword'],
                'ai_expanded_at' => now(),
                'used_count' => 0,
                'usage_count' => 0,
            ]);

            $importedCount++;
        }

        // 更新关键词库的关键词数量
        if ($importedCount > 0) {
            KeywordLibrary::query()
                ->whereKey($libraryId)
                ->increment('keyword_count', $importedCount);
        }

        Log::info('Keyword expansion saved', [
            'library_id' => $libraryId,
            'imported_count' => $importedCount,
        ]);

        return $importedCount;
    }
}
