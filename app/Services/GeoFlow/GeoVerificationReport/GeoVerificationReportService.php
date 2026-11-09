<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoVerificationReport;

use App\Models\Article;
use App\Models\CitationVerification;
use App\Models\GeoVerificationReport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * GEO 验证报告生成服务
 * 
 * 生成文章的 GEO 验证报告，包括：
 * - 引用验证统计和分析
 * - 内容质量评估
 * - GEO 优化建议
 * - 报告 HTML 生成
 */
class GeoVerificationReportService
{
    /**
     * 为文章生成 GEO 验证报告
     *
     * @param int $articleId 文章 ID
     * @param string|null $generatedBy 生成者
     * @return GeoVerificationReport
     */
    public function generateReport(int $articleId, ?string $generatedBy = null): GeoVerificationReport
    {
        $article = Article::query()->find($articleId);
        if (!$article) {
            throw new \InvalidArgumentException("Article {$articleId} not found");
        }

        $startTime = microtime(true);

        // 创建或获取报告
        $report = GeoVerificationReport::query()
            ->ofArticle($articleId)
            ->ofStatus(GeoVerificationReport::STATUS_COMPLETED)
            ->first();

        if (!$report) {
            $report = GeoVerificationReport::query()->create([
                'article_id' => $articleId,
                'status' => GeoVerificationReport::STATUS_GENERATING,
                'generated_by' => $generatedBy,
            ]);
        } else {
            $report->update([
                'status' => GeoVerificationReport::STATUS_GENERATING,
            ]);
        }

        try {
            // 收集引用验证数据
            $citationStats = $this->collectCitationStats($articleId);
            
            // 分析内容质量
            $qualityAnalysis = $this->analyzeContentQuality($article);
            
            // 生成优化建议
            $recommendations = $this->generateRecommendations($citationStats, $qualityAnalysis);
            
            // 计算综合评分
            $overallScore = $this->calculateOverallScore($citationStats, $qualityAnalysis);
            
            // 生成报告摘要
            $summary = $this->generateSummary($citationStats, $qualityAnalysis, $overallScore);
            
            // 生成报告 HTML
            $reportHtml = $this->generateReportHtml($article, $citationStats, $qualityAnalysis, $recommendations, $overallScore);

            $endTime = microtime(true);
            $generationTimeMs = (int) (($endTime - $startTime) * 1000);

            // 更新报告
            $report->update([
                'status' => GeoVerificationReport::STATUS_COMPLETED,
                'generated_at' => now(),
                'total_citations' => $citationStats['total'],
                'accurate_citations' => $citationStats['accurate'],
                'inaccurate_citations' => $citationStats['inaccurate'],
                'partially_accurate_citations' => $citationStats['partially_accurate'],
                'unreachable_citations' => $citationStats['unreachable'],
                'failed_verifications' => $citationStats['failed'],
                'average_citation_score' => $citationStats['average_score'],
                'content_quality_score' => $qualityAnalysis['score'],
                'geo_optimization_score' => $qualityAnalysis['geo_score'],
                'overall_score' => $overallScore,
                'summary' => $summary,
                'citation_analysis' => $citationStats,
                'quality_analysis' => $qualityAnalysis,
                'recommendations' => $recommendations,
                'report_html' => $reportHtml,
                'generation_time_ms' => $generationTimeMs,
            ]);

            Log::info('GEO verification report generated', [
                'article_id' => $articleId,
                'report_id' => $report->id,
                'overall_score' => $overallScore,
                'generation_time_ms' => $generationTimeMs,
            ]);

        } catch (\Exception $e) {
            Log::error('GEO verification report generation failed', [
                'article_id' => $articleId,
                'error' => $e->getMessage(),
            ]);

            $report->update([
                'status' => GeoVerificationReport::STATUS_FAILED,
            ]);

            throw $e;
        }

        return $report->fresh();
    }

    /**
     * 收集引用验证统计
     */
    private function collectCitationStats(int $articleId): array
    {
        $verifications = CitationVerification::query()
            ->ofArticle($articleId)
            ->get();

        $stats = [
            'total' => $verifications->count(),
            'accurate' => $verifications->where('verification_result', CitationVerification::RESULT_ACCURATE)->count(),
            'inaccurate' => $verifications->where('verification_result', CitationVerification::RESULT_INACCURATE)->count(),
            'partially_accurate' => $verifications->where('verification_result', CitationVerification::RESULT_PARTIALLY_ACCURATE)->count(),
            'unreachable' => $verifications->where('verification_result', CitationVerification::RESULT_UNREACHABLE)->count(),
            'failed' => $verifications->where('verification_status', CitationVerification::STATUS_FAILED)->count(),
            'average_score' => (int) ($verifications->whereNotNull('verification_score')->avg('verification_score') ?? 0),
            'by_type' => [],
            'recent_issues' => [],
        ];

        // 按类型统计
        foreach (CitationVerification::getTypes() as $typeKey => $typeLabel) {
            $typeVerifications = $verifications->where('citation_type', $typeKey);
            $stats['by_type'][$typeKey] = [
                'label' => $typeLabel,
                'total' => $typeVerifications->count(),
                'accurate' => $typeVerifications->where('verification_result', CitationVerification::RESULT_ACCURATE)->count(),
            ];
        }

        // 收集最近的问题
        $issues = $verifications->filter(function ($v) {
            return in_array($v->verification_result, [
                CitationVerification::RESULT_INACCURATE,
                CitationVerification::RESULT_PARTIALLY_ACCURATE,
            ]);
        })->take(5)->map(function ($v) {
            return [
                'url' => $v->citation_url,
                'title' => $v->citation_title,
                'result' => $v->verification_result,
                'feedback' => $v->verification_feedback,
            ];
        })->values()->all();

        $stats['recent_issues'] = $issues;

        return $stats;
    }

    /**
     * 分析内容质量
     */
    private function analyzeContentQuality(Article $article): array
    {
        $content = $article->content ?? '';
        
        // 字数统计
        $wordCount = mb_strlen(strip_tags($content));
        
        // 标题结构
        $headingCount = preg_match_all('/<h[1-6][^>]*>/i', $content);
        $h1Count = preg_match_all('/<h1[^>]*>/i', $content);
        $h2Count = preg_match_all('/<h2[^>]*>/i', $content);
        
        // 段落数
        $paragraphCount = preg_match_all('/<p[^>]*>/i', $content);
        
        // 列表数
        $listCount = preg_match_all('/<[uo]l[^>]*>/i', $content);
        
        // 表格数
        $tableCount = preg_match_all('/<table[^>]*>/i', $content);
        
        // 图片数
        $imageCount = preg_match_all('/<img[^>]*>/i', $content);
        
        // 链接数
        $linkCount = preg_match_all('/<a[^>]*>/i', $content);

        // 内容质量评分 (0-100)
        $qualityScore = 0;
        
        // 字数评分 (30 分)
        if ($wordCount >= 2000) {
            $qualityScore += 30;
        } elseif ($wordCount >= 1000) {
            $qualityScore += 20;
        } elseif ($wordCount >= 500) {
            $qualityScore += 10;
        }
        
        // 结构评分 (30 分)
        if ($h1Count === 1 && $h2Count >= 3) {
            $qualityScore += 30;
        } elseif ($h1Count === 1 && $h2Count >= 1) {
            $qualityScore += 20;
        } elseif ($headingCount > 0) {
            $qualityScore += 10;
        }
        
        // 丰富度评分 (40 分)
        $richness = ($listCount * 5) + ($tableCount * 10) + ($imageCount * 5);
        $qualityScore += min(40, $richness);

        // GEO 优化评分 (0-100)
        $geoScore = 0;
        
        // 引用密度 (40 分)
        $citationDensity = $linkCount / max(1, $wordCount / 100);
        if ($citationDensity >= 2) {
            $geoScore += 40;
        } elseif ($citationDensity >= 1) {
            $geoScore += 25;
        } elseif ($citationDensity >= 0.5) {
            $geoScore += 10;
        }
        
        // 结构化数据 (30 分)
        if ($tableCount > 0 || $listCount >= 3) {
            $geoScore += 30;
        } elseif ($listCount > 0) {
            $geoScore += 15;
        }
        
        // 多媒体 (30 分)
        if ($imageCount >= 3) {
            $geoScore += 30;
        } elseif ($imageCount >= 1) {
            $geoScore += 15;
        }

        return [
            'score' => $qualityScore,
            'geo_score' => $geoScore,
            'word_count' => $wordCount,
            'heading_count' => $headingCount,
            'h1_count' => $h1Count,
            'h2_count' => $h2Count,
            'paragraph_count' => $paragraphCount,
            'list_count' => $listCount,
            'table_count' => $tableCount,
            'image_count' => $imageCount,
            'link_count' => $linkCount,
            'citation_density' => round($citationDensity, 2),
        ];
    }

    /**
     * 生成优化建议
     */
    private function generateRecommendations(array $citationStats, array $qualityAnalysis): array
    {
        $recommendations = [];

        // 引用相关建议
        if ($citationStats['total'] === 0) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'citation',
                'title' => '添加引用来源',
                'description' => '文章目前没有引用来源，建议添加权威来源的引用以提高可信度。',
            ];
        } elseif ($citationStats['average_score'] < 70) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'citation',
                'title' => '改进引用质量',
                'description' => '引用的平均评分较低，建议检查并替换不准确的引用来源。',
            ];
        }

        if ($citationStats['inaccurate'] > 0) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'citation',
                'title' => '修正不准确的引用',
                'description' => "发现 {$citationStats['inaccurate']} 个不准确的引用，建议核实并修正。",
            ];
        }

        // 内容质量建议
        if ($qualityAnalysis['word_count'] < 1000) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'content',
                'title' => '增加内容深度',
                'description' => '文章字数较少，建议扩展内容以提供更全面的信息。',
            ];
        }

        if ($qualityAnalysis['h1_count'] !== 1) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'structure',
                'title' => '优化标题结构',
                'description' => '文章应该有且仅有一个 H1 标题。',
            ];
        }

        if ($qualityAnalysis['h2_count'] < 3) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'structure',
                'title' => '增加章节划分',
                'description' => '建议增加 H2 标题来更好地组织内容结构。',
            ];
        }

        // GEO 优化建议
        if ($qualityAnalysis['table_count'] === 0) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'geo',
                'title' => '添加数据表格',
                'description' => '添加表格可以帮助 AI 更好地理解和引用数据。',
            ];
        }

        if ($qualityAnalysis['image_count'] < 2) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'geo',
                'title' => '增加图片内容',
                'description' => '图片可以增强内容的可读性和引用价值。',
            ];
        }

        if ($qualityAnalysis['citation_density'] < 1) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'geo',
                'title' => '提高引用密度',
                'description' => '建议增加更多权威来源的引用，提高内容的可信度。',
            ];
        }

        return $recommendations;
    }

    /**
     * 计算综合评分
     */
    private function calculateOverallScore(array $citationStats, array $qualityAnalysis): int
    {
        $scores = [];

        if ($citationStats['average_score'] > 0) {
            $scores[] = $citationStats['average_score'];
        }

        if ($qualityAnalysis['score'] > 0) {
            $scores[] = $qualityAnalysis['score'];
        }

        if ($qualityAnalysis['geo_score'] > 0) {
            $scores[] = $qualityAnalysis['geo_score'];
        }

        if (empty($scores)) {
            return 0;
        }

        return (int) round(array_sum($scores) / count($scores));
    }

    /**
     * 生成报告摘要
     */
    private function generateSummary(array $citationStats, array $qualityAnalysis, int $overallScore): string
    {
        $parts = [];

        // 总体评价
        if ($overallScore >= 90) {
            $parts[] = '文章整体质量优秀';
        } elseif ($overallScore >= 75) {
            $parts[] = '文章整体质量良好';
        } elseif ($overallScore >= 60) {
            $parts[] = '文章整体质量及格';
        } else {
            $parts[] = '文章整体质量需要改进';
        }

        // 引用情况
        if ($citationStats['total'] > 0) {
            $accuracyRate = (int) round(($citationStats['accurate'] / $citationStats['total']) * 100);
            $parts[] = "共 {$citationStats['total']} 个引用，准确率 {$accuracyRate}%";
        } else {
            $parts[] = '文章未包含引用来源';
        }

        // 内容质量
        $parts[] = "内容质量评分 {$qualityAnalysis['score']} 分";

        return implode('。', $parts) . '。';
    }

    /**
     * 生成报告 HTML
     */
    private function generateReportHtml(
        Article $article,
        array $citationStats,
        array $qualityAnalysis,
        array $recommendations,
        int $overallScore
    ): string {
        $scoreColor = match (true) {
            $overallScore >= 90 => 'green',
            $overallScore >= 75 => 'blue',
            $overallScore >= 60 => 'yellow',
            default => 'red',
        };

        $scoreGrade = match (true) {
            $overallScore >= 90 => '优秀',
            $overallScore >= 75 => '良好',
            $overallScore >= 60 => '及格',
            default => '需改进',
        };

        // XSS 防护：转义所有用户可控数据
        $safeTitle = e($article->title);
        $safeGeneratedAt = e(now()->format('Y-m-d H:i:s'));
        $safeSummary = e($this->generateSummary($citationStats, $qualityAnalysis, $overallScore));

        $html = <<<HTML
<div class="geo-verification-report">
    <header class="report-header">
        <h1>GEO 验证报告</h1>
        <p class="report-meta">文章：{$safeTitle} | 生成时间：{$safeGeneratedAt}</p>
    </header>

    <section class="report-summary">
        <h2>报告摘要</h2>
        <div class="summary-score">
            <span class="score-value text-{$scoreColor}-600">{$overallScore}</span>
            <span class="score-grade">{$scoreGrade}</span>
        </div>
        <p class="summary-text">{$safeSummary}</p>
    </section>

    <section class="citation-analysis">
        <h2>引用分析</h2>
        <div class="stats-grid">
            <div class="stat-card">
                <span class="stat-label">总引用数</span>
                <span class="stat-value">{$citationStats['total']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">准确引用</span>
                <span class="stat-value text-green-600">{$citationStats['accurate']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">不准确引用</span>
                <span class="stat-value text-red-600">{$citationStats['inaccurate']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">平均评分</span>
                <span class="stat-value">{$citationStats['average_score']}</span>
            </div>
        </div>
    </section>

    <section class="quality-analysis">
        <h2>内容质量分析</h2>
        <div class="stats-grid">
            <div class="stat-card">
                <span class="stat-label">字数</span>
                <span class="stat-value">{$qualityAnalysis['word_count']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">标题数</span>
                <span class="stat-value">{$qualityAnalysis['heading_count']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">表格数</span>
                <span class="stat-value">{$qualityAnalysis['table_count']}</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">图片数</span>
                <span class="stat-value">{$qualityAnalysis['image_count']}</span>
            </div>
        </div>
    </section>

    <section class="recommendations">
        <h2>优化建议</h2>
        <ul class="recommendation-list">
HTML;

        foreach ($recommendations as $rec) {
            $priorityColor = match ($rec['priority']) {
                'high' => 'red',
                'medium' => 'yellow',
                default => 'blue',
            };

            // XSS 防护：转义建议标题和描述
            $safeRecTitle = e($rec['title']);
            $safeRecDesc = e($rec['description']);
            $safePriority = e($rec['priority']);

            $html .= <<<HTML
            <li class="recommendation-item priority-{$rec['priority']}">
                <span class="priority-badge bg-{$priorityColor}-100 text-{$priorityColor}-800">{$safePriority}</span>
                <strong>{$safeRecTitle}</strong>
                <p>{$safeRecDesc}</p>
            </li>
HTML;
        }

        $html .= <<<HTML
        </ul>
    </section>
</div>
HTML;

        return $html;
    }

    /**
     * 获取文章的最新报告
     */
    public function getLatestReport(int $articleId): ?GeoVerificationReport
    {
        return GeoVerificationReport::query()
            ->ofArticle($articleId)
            ->ofStatus(GeoVerificationReport::STATUS_COMPLETED)
            ->orderByDesc('generated_at')
            ->first();
    }

    /**
     * 获取所有文章的报告统计
     */
    public function getReportStats(): array
    {
        $reports = GeoVerificationReport::query()
            ->ofStatus(GeoVerificationReport::STATUS_COMPLETED)
            ->get();

        return [
            'total' => $reports->count(),
            'average_score' => (int) ($reports->avg('overall_score') ?? 0),
            'excellent' => $reports->where('overall_score', '>=', 90)->count(),
            'good' => $reports->whereBetween('overall_score', [75, 89])->count(),
            'pass' => $reports->whereBetween('overall_score', [60, 74])->count(),
            'needs_improvement' => $reports->where('overall_score', '<', 60)->count(),
        ];
    }
}
