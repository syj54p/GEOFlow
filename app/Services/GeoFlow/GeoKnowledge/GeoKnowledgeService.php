<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoKnowledge;

use App\Models\Article;
use App\Models\GeoKnowledge;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GeoKnowledgeService
{
    /**
     * Search knowledge base entries
     */
    public function search(
        ?string $query = null,
        ?string $category = null,
        ?string $sourceType = null,
        ?int $minConfidence = null,
        int $perPage = 20
    ): \Illuminate\Contracts\Pagination\LengthAwarePaginator {
        $builder = GeoKnowledge::query()->active();

        if ($query) {
            $builder->where(function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                    ->orWhere('content', 'like', "%{$query}%")
                    ->orWhere('tags', 'like', "%{$query}%");
            });
        }

        if ($category) {
            $builder->ofCategory($category);
        }

        if ($sourceType) {
            $builder->ofSourceType($sourceType);
        }

        if ($minConfidence !== null) {
            $builder->withMinConfidence($minConfidence);
        }

        return $builder->orderByDesc('confidence')
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }

    /**
     * Create a new knowledge entry
     */
    public function create(array $data): GeoKnowledge
    {
        return GeoKnowledge::query()->create([
            'title' => $data['title'],
            'content' => $data['content'],
            'category' => $data['category'] ?? GeoKnowledge::CATEGORY_GEO_RULE,
            'tags' => $data['tags'] ?? null,
            'source_type' => $data['source_type'] ?? GeoKnowledge::SOURCE_MANUAL,
            'confidence' => $data['confidence'] ?? 80,
            'source_url' => $data['source_url'] ?? null,
            'related_keywords' => $data['related_keywords'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /**
     * Update a knowledge entry
     */
    public function update(GeoKnowledge $knowledge, array $data): GeoKnowledge
    {
        $knowledge->update(array_filter($data, fn($v) => $v !== null));
        return $knowledge->refresh();
    }

    /**
     * Delete a knowledge entry
     */
    public function delete(GeoKnowledge $knowledge): bool
    {
        return $knowledge->delete();
    }

    /**
     * Get statistics for the knowledge base
     */
    public function getStats(): array
    {
        return [
            'total' => GeoKnowledge::query()->active()->count(),
            'categories' => GeoKnowledge::query()->active()
                ->select('category', DB::raw('COUNT(*) as count'))
                ->groupBy('category')
                ->pluck('count', 'category')
                ->toArray(),
            'source_types' => GeoKnowledge::query()->active()
                ->select('source_type', DB::raw('COUNT(*) as count'))
                ->groupBy('source_type')
                ->pluck('count', 'source_type')
                ->toArray(),
            'avg_confidence' => (int) round(GeoKnowledge::query()->active()->avg('confidence') ?? 0),
            'total_usage' => GeoKnowledge::query()->sum('usage_count'),
        ];
    }

    /**
     * Generate smart suggestions for an article based on knowledge base
     */
    public function generateSuggestions(Article $article, int $limit = 5): array
    {
        $suggestions = [];

        // 1. Find relevant knowledge by article keywords
        $articleKeywords = $this->extractKeywords($article);
        $relevantKnowledge = $this->findRelevantKnowledge($articleKeywords, $limit * 2);

        // 2. Analyze article content for improvement areas
        $contentAnalysis = $this->analyzeArticleContent($article);

        // 3. Generate suggestions based on knowledge matches and content analysis
        foreach ($relevantKnowledge as $knowledge) {
            $suggestion = $this->buildSuggestionFromKnowledge($knowledge, $article, $contentAnalysis);
            if ($suggestion) {
                $suggestions[] = $suggestion;
            }
        }

        // 4. Add content-based suggestions if we have room
        if (count($suggestions) < $limit) {
            $contentSuggestions = $this->generateContentBasedSuggestions($article, $contentAnalysis);
            $suggestions = array_merge($suggestions, $contentSuggestions);
        }

        // 5. Sort by priority and limit
        usort($suggestions, fn($a, $b) => ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0));

        return array_slice($suggestions, 0, $limit);
    }

    /**
     * Extract keywords from article
     */
    private function extractKeywords(Article $article): array
    {
        $keywords = [];

        // From article keywords field
        if (!empty($article->keywords)) {
            $keywords = array_merge($keywords, array_map('trim', explode(',', $article->keywords)));
        }

        // From title
        if (!empty($article->title)) {
            $keywords[] = $article->title;
        }

        return array_unique(array_filter($keywords));
    }

    /**
     * Find relevant knowledge entries
     */
    private function findRelevantKnowledge(array $keywords, int $limit = 10): Collection
    {
        if (empty($keywords)) {
            return GeoKnowledge::query()->active()
                ->withMinConfidence(60)
                ->orderByDesc('confidence')
                ->orderByDesc('usage_count')
                ->limit($limit)
                ->get();
        }

        $query = GeoKnowledge::query()->active()->withMinConfidence(50);

        $query->where(function ($q) use ($keywords) {
            foreach ($keywords as $keyword) {
                $q->orWhere('related_keywords', 'like', "%{$keyword}%");
                $q->orWhere('tags', 'like', "%{$keyword}%");
                $q->orWhere('title', 'like', "%{$keyword}%");
                $q->orWhere('content', 'like', "%{$keyword}%");
            }
        });

        return $query->orderByDesc('confidence')
            ->orderByDesc('usage_count')
            ->limit($limit)
            ->get();
    }

    /**
     * Analyze article content for GEO quality
     */
    private function analyzeArticleContent(Article $article): array
    {
        $content = $article->content ?? '';
        $analysis = [
            'word_count' => mb_strlen(strip_tags($content)),
            'has_headings' => preg_match('/^#{1,6}\s/m', $content) > 0,
            'heading_count' => preg_match_all('/^#{1,6}\s/m', $content),
            'has_lists' => preg_match('/^[-*]\s|^\d+\.\s/m', $content) > 0,
            'has_citations' => preg_match('/\[([^\]]+)\]\(([^)]+)\)/', $content) > 0,
            'citation_count' => preg_match_all('/\[([^\]]+)\]\(([^)]+)\)/', $content),
            'has_blockquotes' => preg_match('/^>\s/m', $content) > 0,
            'has_code_blocks' => preg_match('/```/', $content) > 0,
            'has_tables' => preg_match('/\|.*\|/', $content) > 0,
        ];

        // Calculate basic GEO score
        $score = 0;
        if ($analysis['word_count'] >= 800) $score += 20;
        elseif ($analysis['word_count'] >= 400) $score += 10;
        if ($analysis['has_headings']) $score += 15;
        if ($analysis['has_lists']) $score += 10;
        if ($analysis['has_citations']) $score += 25;
        if ($analysis['has_blockquotes']) $score += 10;
        if ($analysis['has_tables']) $score += 10;
        if ($analysis['word_count'] >= 1500) $score += 10;

        $analysis['geo_score'] = min(100, $score);

        return $analysis;
    }

    /**
     * Build a suggestion from a knowledge entry
     */
    private function buildSuggestionFromKnowledge(
        GeoKnowledge $knowledge,
        Article $article,
        array $contentAnalysis
    ): ?array {
        $priority = $this->calculateSuggestionPriority($knowledge, $contentAnalysis);

        if ($priority <= 0) {
            return null;
        }

        return [
            'id' => 'knowledge_' . $knowledge->id,
            'type' => 'knowledge_based',
            'title' => $this->generateSuggestionTitle($knowledge, $contentAnalysis),
            'description' => $knowledge->content,
            'category' => $knowledge->category,
            'priority' => $priority,
            'confidence' => $knowledge->confidence,
            'knowledge_id' => $knowledge->id,
            'action_label' => '应用此建议',
            'action_type' => 'apply_knowledge',
        ];
    }

    /**
     * Calculate suggestion priority based on knowledge and content analysis
     */
    private function calculateSuggestionPriority(GeoKnowledge $knowledge, array $contentAnalysis): int
    {
        $priority = $knowledge->confidence;

        // Boost priority based on category relevance
        if ($knowledge->category === GeoKnowledge::CATEGORY_CITATION_PATTERN && !$contentAnalysis['has_citations']) {
            $priority += 30;
        }
        if ($knowledge->category === GeoKnowledge::CATEGORY_QUALITY_STANDARD) {
            $priority += 10;
        }
        if ($knowledge->category === GeoKnowledge::CATEGORY_OPTIMIZATION_TIP && $contentAnalysis['geo_score'] < 60) {
            $priority += 20;
        }

        // Reduce priority for frequently used knowledge
        if ($knowledge->usage_count > 10) {
            $priority -= 10;
        }

        return max(0, min(100, $priority));
    }

    /**
     * Generate a human-readable suggestion title
     */
    private function generateSuggestionTitle(GeoKnowledge $knowledge, array $contentAnalysis): string
    {
        $categoryLabels = GeoKnowledge::getCategoryLabels();
        $categoryLabel = $categoryLabels[$knowledge->category] ?? $knowledge->category;

        return "[{$categoryLabel}] {$knowledge->title}";
    }

    /**
     * Generate content-based suggestions without knowledge base
     */
    private function generateContentBasedSuggestions(Article $article, array $contentAnalysis): array
    {
        $suggestions = [];

        // Suggest adding citations if none exist
        if (!$contentAnalysis['has_citations']) {
            $suggestions[] = [
                'id' => 'content_no_citations',
                'type' => 'content_based',
                'title' => '[优化建议] 添加权威引用来源',
                'description' => '当前文章没有引用外部来源。添加权威引用可以显著提升 GEO 可信度评分，建议至少添加 3-5 个高质量引用。',
                'category' => GeoKnowledge::CATEGORY_OPTIMIZATION_TIP,
                'priority' => 80,
                'confidence' => 90,
                'knowledge_id' => null,
                'action_label' => '查找引用来源',
                'action_type' => 'find_citations',
            ];
        }

        // Suggest improving structure if no headings
        if (!$contentAnalysis['has_headings']) {
            $suggestions[] = [
                'id' => 'content_no_headings',
                'type' => 'content_based',
                'title' => '[优化建议] 添加标题结构',
                'description' => '文章缺少标题层级结构。使用 H2/H3 标题划分内容段落，有助于搜索引擎理解文章结构和主题层次。',
                'category' => GeoKnowledge::CATEGORY_OPTIMIZATION_TIP,
                'priority' => 70,
                'confidence' => 85,
                'knowledge_id' => null,
                'action_label' => '自动生成分段',
                'action_type' => 'generate_headings',
            ];
        }

        // Suggest expanding content if too short
        if ($contentAnalysis['word_count'] < 400) {
            $suggestions[] = [
                'id' => 'content_too_short',
                'type' => 'content_based',
                'title' => '[优化建议] 扩展文章内容',
                'description' => '当前文章正文仅 ' . $contentAnalysis['word_count'] . ' 字。建议扩展到 800 字以上，增加深度分析和数据支撑，提升 GEO 评分。',
                'category' => GeoKnowledge::CATEGORY_QUALITY_STANDARD,
                'priority' => 75,
                'confidence' => 80,
                'knowledge_id' => null,
                'action_label' => 'AI 扩展内容',
                'action_type' => 'expand_content',
            ];
        }

        // Suggest adding structured data
        if (!$contentAnalysis['has_tables'] && !$contentAnalysis['has_lists']) {
            $suggestions[] = [
                'id' => 'content_no_structure',
                'type' => 'content_based',
                'title' => '[优化建议] 添加结构化内容',
                'description' => '文章缺少表格或列表等结构化内容。添加数据表格或要点列表有助于提升内容可读性和搜索引擎抓取效率。',
                'category' => GeoKnowledge::CATEGORY_BEST_PRACTICE,
                'priority' => 60,
                'confidence' => 75,
                'knowledge_id' => null,
                'action_label' => '生成结构化内容',
                'action_type' => 'generate_structure',
            ];
        }

        return $suggestions;
    }

    /**
     * Apply a knowledge suggestion to an article (record usage)
     */
    public function applySuggestion(int $knowledgeId): void
    {
        $knowledge = GeoKnowledge::query()->find($knowledgeId);
        if ($knowledge) {
            $knowledge->incrementUsage();
        }
    }

    /**
     * Calculate overall GEO score for an article
     */
    public function calculateArticleGeoScore(Article $article): array
    {
        $contentAnalysis = $this->analyzeArticleContent($article);
        $suggestions = $this->generateSuggestions($article, 10);

        $highPriorityCount = count(array_filter($suggestions, fn($s) => ($s['priority'] ?? 0) >= 70));
        $mediumPriorityCount = count(array_filter($suggestions, fn($s) => ($s['priority'] ?? 0) >= 40 && ($s['priority'] ?? 0) < 70));

        // Deduct from base content score based on outstanding suggestions
        $deduction = $highPriorityCount * 5 + $mediumPriorityCount * 2;
        $finalScore = max(0, min(100, $contentAnalysis['geo_score'] - $deduction + 20));

        return [
            'score' => $finalScore,
            'grade' => $this->scoreToGrade($finalScore),
            'content_analysis' => $contentAnalysis,
            'suggestion_count' => count($suggestions),
            'high_priority_count' => $highPriorityCount,
            'medium_priority_count' => $mediumPriorityCount,
        ];
    }

    /**
     * Convert score to grade label
     */
    private function scoreToGrade(int $score): string
    {
        if ($score >= 85) return '优秀';
        if ($score >= 70) return '良好';
        if ($score >= 50) return '及格';
        return '需改进';
    }
}
