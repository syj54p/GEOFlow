<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * CC-01: 引用可信度评估
 *
 * 基于 Skill 权威性评估框架的引用可信度维度，评估：
 * - 外部引用质量 (25分)
 * - 数据来源标注 (25分)
 * - 作者/机构资质 (25分)
 * - 内容更新时效性 (25分)
 *
 * 总分 100 分，对应权威性评估中的引用可信度维度（占 30%）
 */
final class CitationCredibilityChecker implements DiagnosisCheckerInterface
{
    /**
     * 权威引用源域名模式
     */
    private const AUTHORITATIVE_SOURCES = [
        // 政府机构
        'gov.cn', 'gov', 'miit.gov.cn', 'ndrc.gov.cn',
        // 教育机构
        'edu.cn', 'ac.cn', 'edu',
        // 研究机构
        'ca.cn', 'cas.cn',
        // 知名咨询机构
        'gartner.com', 'idc.com', 'mckinsey.com', 'bcg.com', 'deloitte.com',
        'forrester.com', 'accenture.com', 'pwc.com', 'ey.com', 'kpmg.com',
        // 权威媒体
        'xinhuanet.com', 'people.com.cn', 'cctv.com', 'chinadaily.com.cn',
        'reuters.com', 'bloomberg.com', 'ft.com', 'wsj.com', 'nytimes.com',
        // 行业报告平台
        'iresearch.cn', 'analysys.cn', '199it.com', 'cbndata.com',
    ];

    /**
     * 数据来源标注模式
     */
    private const SOURCE_ANNOTATION_PATTERNS = [
        '/(?:根据|据|来源|出自|引用|参考)[：:]*\s*[《「"]?[^》」"]+[》」"]?(?:报告|数据|研究|调查|统计)/u',
        '/(?:IDC|Gartner|Forrester|McKinsey|BCG|Deloitte|Accenture|PwC|EY|KPMG|艾瑞|易观|QuestMobile)/u',
        '/\d{4}\s*年.*(?:报告|数据|研究|调查|统计|白皮书)/u',
        '/(?:数据|来源)[：:]\s*[^,，。]+/u',
    ];

    /**
     * 作者资质标识
     */
    private const AUTHOR_CREDENTIAL_PATTERNS = [
        '/(?:作者|编辑|撰文|文)[：:][^,，。]+(?:博士|教授|研究员|分析师|专家|资深)/u',
        '/(?:by|author)[：:]\s*[A-Z][a-z]+\s+[A-Z][a-z]+(?:,\s*(?:PhD|MD|Professor|Analyst))?/iu',
        '/(?:作者简介|关于作者)[：:][^。]+/u',
    ];

    /**
     * 更新日期标识
     */
    private const UPDATE_DATE_PATTERNS = [
        '/(?:更新|发布|创建|日期|时间)[：:]\s*\d{4}[-\/年]\d{1,2}[-\/月]\d{1,2}/u',
        '/(?:updated|published|date)[：:]\s*(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\w*\s+\d{1,2},?\s+\d{4}/iu',
        '/\d{4}[-\/年]\d{1,2}[-\/月]\d{1,2}[日]?(?:\s*更新|发布)?/u',
        '/(?:最后更新|Last updated)[：:]\s*.+/iu',
    ];

    public function checkId(): string
    {
        return 'CC-01';
    }

    public function dimension(): string
    {
        return 'citation_credibility';
    }

    public function defaultSeverity(): string
    {
        return 'medium';
    }

    public function check(Article $article, array $context = []): array
    {
        $content = (string) $article->content;
        $plainText = strip_tags($content);

        // 从上下文获取额外信息
        $authorCredentials = $context['author_credentials'] ?? null;
        $publishDate = $context['publish_date'] ?? $article->published_at ?? $article->created_at;
        $updateDate = $context['update_date'] ?? $article->updated_at;

        // 计算各子维度分数
        $citationQualityScore = $this->scoreCitationQuality($content);
        $sourceAnnotationScore = $this->scoreSourceAnnotation($plainText);
        $authorCredentialScore = $this->scoreAuthorCredentials($content, $authorCredentials);
        $freshnessScore = $this->scoreContentFreshness($content, $publishDate, $updateDate);

        // 总分（各 25 分，满分 100）
        $totalScore = $citationQualityScore + $sourceAnnotationScore + $authorCredentialScore + $freshnessScore;

        $passed = $totalScore >= 60;
        $level = $this->getCredibilityLevel($totalScore);

        $details = [
            'citation_quality_score' => $citationQualityScore,
            'source_annotation_score' => $sourceAnnotationScore,
            'author_credential_score' => $authorCredentialScore,
            'freshness_score' => $freshnessScore,
            'level' => $level,
            'publish_date' => $publishDate?->toDateString(),
            'update_date' => $updateDate?->toDateString(),
        ];

        if ($passed) {
            return [
                'passed' => true,
                'score' => $totalScore,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '引用可信度良好',
                    'description' => "引用可信度评分 {$totalScore}/100（{$level}），内容具备较强的权威性",
                    'severity' => 'info',
                    'dimension' => $this->dimension(),
                    'details' => $details,
                ],
                'recommendation' => null,
            ];
        }

        // 生成针对性建议
        $recommendations = $this->generateRecommendations($details);

        return [
            'passed' => false,
            'score' => $totalScore,
            'finding' => [
                'id' => $this->checkId(),
                'title' => '引用可信度待提升',
                'description' => "引用可信度评分 {$totalScore}/100（{$level}），建议增强引用质量以提升 AI 引用概率",
                'severity' => $this->defaultSeverity(),
                'dimension' => $this->dimension(),
                'details' => $details,
            ],
            'recommendation' => [
                'id' => $this->checkId(),
                'title' => '提升引用可信度',
                'description' => implode('；', $recommendations),
                'impact_score' => 8,
                'fix_guide' => '1) 引用权威来源（政府/研究机构/知名媒体）；2) 标注数据来源和日期；3) 展示作者专业资质；4) 定期更新内容',
                'auto_fixable' => false,
            ],
        ];
    }

    /**
     * 评估外部引用质量（满分 25）
     */
    private function scoreCitationQuality(string $content): int
    {
        // 提取所有链接
        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>/i', $content, $linkMatches);
        $links = $linkMatches[1] ?? [];

        if (empty($links)) {
            // 检查是否有文本形式的引用
            $textCitations = $this->countTextCitations($content);
            if ($textCitations > 0) {
                return min(15, $textCitations * 5);
            }
            return 0;
        }

        $authoritativeCount = 0;
        foreach ($links as $link) {
            $domain = parse_url($link, PHP_URL_HOST);
            if ($domain && $this->isAuthoritativeDomain($domain)) {
                $authoritativeCount++;
            }
        }

        // 评分逻辑
        $score = 0;

        // 引用数量评分（最多 10 分）
        $linkCount = count($links);
        $score += min(10, $linkCount * 2);

        // 权威引用评分（最多 15 分）
        $score += min(15, $authoritativeCount * 5);

        return min(25, $score);
    }

    /**
     * 评估数据来源标注（满分 25）
     */
    private function scoreSourceAnnotation(string $text): int
    {
        $annotationCount = 0;

        foreach (self::SOURCE_ANNOTATION_PATTERNS as $pattern) {
            $matches = preg_match_all($pattern, $text);
            $annotationCount += $matches;
        }

        // 评分逻辑
        return match (true) {
            $annotationCount >= 5 => 25,
            $annotationCount >= 3 => 20,
            $annotationCount >= 2 => 15,
            $annotationCount >= 1 => 10,
            default => 0,
        };
    }

    /**
     * 评估作者/机构资质（满分 25）
     */
    private function scoreAuthorCredentials(string $content, ?string $contextCredentials): int
    {
        // 如果上下文明确提供了作者资质信息
        if ($contextCredentials !== null) {
            return $this->evaluateCredentialString($contextCredentials);
        }

        $credentialCount = 0;

        // 检查内容中的作者资质标识
        foreach (self::AUTHOR_CREDENTIAL_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                $credentialCount++;
            }
        }

        // 检查专业术语使用
        $professionalTerms = preg_match_all('/(?:研究表明|实验数据|统计分析|专业分析|深度解读)/u', $content);
        $credentialCount += min(2, $professionalTerms);

        // 评分逻辑
        return match (true) {
            $credentialCount >= 4 => 25,
            $credentialCount >= 3 => 20,
            $credentialCount >= 2 => 15,
            $credentialCount >= 1 => 10,
            default => 5, // 默认给基础分
        };
    }

    /**
     * 评估内容更新时效性（满分 25）
     */
    private function scoreContentFreshness(string $content, $publishDate, $updateDate): int
    {
        $score = 0;

        // 检查内容中是否标注了日期
        $dateAnnotationFound = false;
        foreach (self::UPDATE_DATE_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                $dateAnnotationFound = true;
                $score += 5;
                break;
            }
        }

        // 基于实际日期计算时效性
        $referenceDate = $updateDate ?? $publishDate;
        if ($referenceDate) {
            $daysSinceUpdate = now()->diffInDays($referenceDate);

            $score += match (true) {
                $daysSinceUpdate <= 30 => 20,    // 1个月内：优秀
                $daysSinceUpdate <= 90 => 15,    // 3个月内：良好
                $daysSinceUpdate <= 180 => 10,   // 6个月内：一般
                $daysSinceUpdate <= 365 => 5,    // 1年内：较差
                default => 0,                    // 超过1年：过时
            };
        } else {
            // 无日期信息，给基础分
            $score += 5;
        }

        return min(25, $score);
    }

    /**
     * 检查域名是否为权威来源
     */
    private function isAuthoritativeDomain(string $domain): bool
    {
        $domain = strtolower($domain);

        foreach (self::AUTHORITATIVE_SOURCES as $source) {
            if ($domain === $source || str_ends_with($domain, '.' . $source)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 统计文本形式的引用数量
     */
    private function countTextCitations(string $content): int
    {
        $count = 0;

        // 检查常见引用格式
        $patterns = [
            '/[《「"][^》」"]+[》」"]/',  // 书名号/引号引用
            '/\[[\d,]+\]/',              // 数字引用标注 [1], [1,2]
            '/\(\w+,\s*\d{4}\)/',        // 学术引用 (Author, 2024)
        ];

        foreach ($patterns as $pattern) {
            $count += preg_match_all($pattern, $content);
        }

        return $count;
    }

    /**
     * 评估资质字符串
     */
    private function evaluateCredentialString(string $credentials): int
    {
        $score = 10; // 基础分

        // 检查高价值资质关键词
        $highValueKeywords = ['博士', '教授', '研究员', 'PhD', 'MD', 'Professor', '专家', '资深'];
        foreach ($highValueKeywords as $keyword) {
            if (stripos($credentials, $keyword) !== false) {
                $score += 5;
            }
        }

        // 检查中等价值资质关键词
        $mediumValueKeywords = ['分析师', '硕士', 'Master', 'MBA', '高级'];
        foreach ($mediumValueKeywords as $keyword) {
            if (stripos($credentials, $keyword) !== false) {
                $score += 3;
            }
        }

        return min(25, $score);
    }

    /**
     * 生成针对性建议
     */
    private function generateRecommendations(array $details): array
    {
        $recommendations = [];

        if ($details['citation_quality_score'] < 15) {
            $recommendations[] = '增加权威来源引用（政府/研究机构/知名媒体）';
        }

        if ($details['source_annotation_score'] < 15) {
            $recommendations[] = '为数据添加来源标注和日期';
        }

        if ($details['author_credential_score'] < 15) {
            $recommendations[] = '展示作者专业资质和背景';
        }

        if ($details['freshness_score'] < 15) {
            $recommendations[] = '更新内容并标注更新日期';
        }

        return $recommendations;
    }

    /**
     * 获取可信度等级标签
     */
    private function getCredibilityLevel(int $score): string
    {
        return match (true) {
            $score >= 80 => '高',
            $score >= 60 => '中高',
            $score >= 40 => '中',
            default => '低',
        };
    }
}
