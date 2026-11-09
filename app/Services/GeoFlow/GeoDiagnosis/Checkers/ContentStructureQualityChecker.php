<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * CSQ-01: 内容结构质量评估
 *
 * 基于 Skill 权威性评估框架的内容结构质量维度，评估：
 * - 标题层级清晰度 (20分)
 * - 段落密度合理性 (20分)
 * - 数据密度 (20分)
 * - 结构化元素使用 (20分)
 * - 关键结论突出度 (20分)
 *
 * 总分 100 分，对应权威性评估中的内容结构质量维度（占 35%）
 */
final class ContentStructureQualityChecker implements DiagnosisCheckerInterface
{
    /**
     * 理想段落长度范围（字符数）
     */
    private const IDEAL_PARAGRAPH_LENGTH = [100, 150];

    /**
     * 数据密度评分阈值（每 100 字的数据点数量）
     */
    private const DATA_DENSITY_THRESHOLDS = [
        'excellent' => 10,  // >= 10 处数据/统计
        'good' => 5,        // 5-10 处
        'fair' => 2,        // 2-5 处
        'poor' => 0,        // < 2 处
    ];

    /**
     * 结构化元素类型
     */
    private const STRUCTURED_ELEMENTS = [
        'table' => '/<table[\s>]/i',
        'list_ul' => '/<ul[\s>]/i',
        'list_ol' => '/<ol[\s>]/i',
        'blockquote' => '/<blockquote[\s>]/i',
        'code_block' => '/<pre[\s>]/i',
        'bold_conclusion' => '/<(strong|b)>([^<]*(结论|总结|推荐|适合|评分)[^<]*)<\/\1>/iu',
    ];

    public function checkId(): string
    {
        return 'CSQ-01';
    }

    public function dimension(): string
    {
        return 'content_structure_quality';
    }

    public function defaultSeverity(): string
    {
        return 'medium';
    }

    public function check(Article $article, array $context = []): array
    {
        $content = (string) $article->content;
        $plainText = strip_tags($content);

        // 计算各子维度分数
        $headingScore = $this->scoreHeadingHierarchy($content);
        $paragraphScore = $this->scoreParagraphDensity($plainText);
        $dataDensityScore = $this->scoreDataDensity($plainText);
        $structuredElementScore = $this->scoreStructuredElements($content);
        $conclusionScore = $this->scoreConclusionProminence($content, $plainText);

        // 总分（各 20 分，满分 100）
        $totalScore = $headingScore + $paragraphScore + $dataDensityScore + $structuredElementScore + $conclusionScore;

        $passed = $totalScore >= 60;
        $level = $this->getQualityLevel($totalScore);

        $details = [
            'heading_score' => $headingScore,
            'paragraph_score' => $paragraphScore,
            'data_density_score' => $dataDensityScore,
            'structured_element_score' => $structuredElementScore,
            'conclusion_score' => $conclusionScore,
            'level' => $level,
        ];

        if ($passed) {
            return [
                'passed' => true,
                'score' => $totalScore,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '内容结构质量良好',
                    'description' => "内容结构评分 {$totalScore}/100（{$level}），具备良好的可读性和 AI 引用潜力",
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
                'title' => '内容结构质量待优化',
                'description' => "内容结构评分 {$totalScore}/100（{$level}），建议优化以提升 AI 引用概率",
                'severity' => $this->defaultSeverity(),
                'dimension' => $this->dimension(),
                'details' => $details,
            ],
            'recommendation' => [
                'id' => $this->checkId(),
                'title' => '优化内容结构',
                'description' => implode('；', $recommendations),
                'impact_score' => 7,
                'fix_guide' => '参考 GEO 最佳实践：1) 确保 H1→H2→H3 层级清晰；2) 段落控制在 100-150 字；3) 添加数据支撑和对比表格；4) 关键结论加粗突出',
                'auto_fixable' => false,
            ],
        ];
    }

    /**
     * 评估标题层级清晰度（满分 20）
     */
    private function scoreHeadingHierarchy(string $content): int
    {
        preg_match_all('/<h([1-6])[\s>]/i', $content, $matches);
        $levels = array_map('intval', $matches[1] ?? []);

        if (empty($levels)) {
            return 0;
        }

        $score = 20;

        // 检查是否有 H1
        if (!in_array(1, $levels, true)) {
            $score -= 5;
        }

        // 检查层级跳跃
        $jumps = 0;
        for ($i = 1; $i < count($levels); $i++) {
            $diff = $levels[$i] - $levels[$i - 1];
            if ($diff > 1) {
                $jumps++;
            }
        }
        $score -= min(10, $jumps * 3);

        // 检查层级深度（至少 H1-H2-H3）
        $uniqueLevels = array_unique($levels);
        sort($uniqueLevels);
        if (count($uniqueLevels) < 3) {
            $score -= 5;
        }

        return max(0, $score);
    }

    /**
     * 评估段落密度合理性（满分 20）
     */
    private function scoreParagraphDensity(string $text): int
    {
        // 按段落分割
        $paragraphs = preg_split('/\n\s*\n/', $text);
        $paragraphs = array_filter(array_map('trim', $paragraphs), fn($p) => mb_strlen($p) > 0);

        if (empty($paragraphs)) {
            return 0;
        }

        $lengths = array_map('mb_strlen', $paragraphs);
        $avgLength = array_sum($lengths) / count($lengths);

        // 计算理想范围内的段落比例
        $idealCount = 0;
        foreach ($lengths as $len) {
            if ($len >= self::IDEAL_PARAGRAPH_LENGTH[0] && $len <= self::IDEAL_PARAGRAPH_LENGTH[1] * 2) {
                $idealCount++;
            }
        }
        $idealRatio = $idealCount / count($lengths);

        // 评分逻辑
        $score = 20;

        // 平均段落长度评估
        if ($avgLength < 50) {
            $score -= 8; // 段落过短
        } elseif ($avgLength > 300) {
            $score -= 10; // 段落过长
        } elseif ($avgLength > 200) {
            $score -= 5;
        }

        // 理想段落比例评估
        if ($idealRatio < 0.3) {
            $score -= 8;
        } elseif ($idealRatio < 0.6) {
            $score -= 4;
        }

        return max(0, $score);
    }

    /**
     * 评估数据密度（满分 20）
     */
    private function scoreDataDensity(string $text): int
    {
        $charCount = mb_strlen($text);
        if ($charCount === 0) {
            return 0;
        }

        // 统计数据点：数字、百分比、金额等
        $numbers = preg_match_all('/\d+(?:\.\d+)?%?/', $text, $numberMatches);
        $percentages = preg_match_all('/\d+(?:\.\d+)?%/', $text);
        $moneyAmounts = preg_match_all('/[¥$€£]\s*\d+|\d+\s*[元美欧英]/', $text);
        $comparisons = preg_match_all('/(?:提升|降低|增长|减少|超过|达到|约|近)\s*\d+/u', $text);

        // 去重（百分比已包含在数字中）
        $dataPoints = $numbers + $moneyAmounts + $comparisons;

        // 计算每 100 字的数据密度
        $density = ($dataPoints / $charCount) * 100;

        // 根据密度评分
        return match (true) {
            $density >= self::DATA_DENSITY_THRESHOLDS['excellent'] => 20,
            $density >= self::DATA_DENSITY_THRESHOLDS['good'] => 15,
            $density >= self::DATA_DENSITY_THRESHOLDS['fair'] => 10,
            $density > 0 => 5,
            default => 0,
        };
    }

    /**
     * 评估结构化元素使用（满分 20）
     */
    private function scoreStructuredElements(string $content): int
    {
        $foundElements = 0;
        $elementTypes = [];

        foreach (self::STRUCTURED_ELEMENTS as $type => $pattern) {
            if (preg_match($pattern, $content)) {
                $foundElements++;
                $elementTypes[] = $type;
            }
        }

        // 额外检查：数据表格
        if (preg_match_all('/\|[^\n]+\|[\s\S]*?\|[^\n]+\|/m', $content, $tableMatches)) {
            // Markdown 表格
            foreach ($tableMatches[0] as $table) {
                $rows = substr_count($table, "\n") + 1;
                if ($rows >= 3 && !in_array('markdown_table', $elementTypes, true)) {
                    $foundElements++;
                    $elementTypes[] = 'markdown_table';
                    break;
                }
            }
        }

        // 评分：至少使用 2 种结构化元素
        return match (true) {
            $foundElements >= 5 => 20,
            $foundElements >= 3 => 15,
            $foundElements >= 2 => 10,
            $foundElements >= 1 => 5,
            default => 0,
        };
    }

    /**
     * 评估关键结论突出度（满分 20）
     */
    private function scoreConclusionProminence(string $content, string $plainText): int
    {
        $score = 0;

        // 检查是否有明确的结论标记
        $conclusionPatterns = [
            '/(?:结论|总结|结语|综上所述)[：:]/u',
            '/\*\*(?:核心|主要|关键)?(?:结论|要点|发现)[：:]?\*\*/u',
            '/<(?:strong|b)>(?:核心|主要|关键)?(?:结论|要点|发现)[：:]?<\/(?:strong|b)>/u',
        ];

        foreach ($conclusionPatterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $score += 5;
                break;
            }
        }

        // 检查是否有推荐指数/评分
        if (preg_match('/(?:推荐指数|评分|评价)[：:]\s*[⭐*]+/u', $content)) {
            $score += 5;
        }

        // 检查是否有适合人群/场景
        if (preg_match('/(?:适合|适用|推荐)[人群|场景|对象]/u', $content)) {
            $score += 5;
        }

        // 检查关键结论是否加粗
        if (preg_match('/<(?:strong|b)>(?:核心|关键|重要|总结)[^<]*<\/(?:strong|b)>/u', $content)) {
            $score += 5;
        }

        return min(20, $score);
    }

    /**
     * 生成针对性建议
     */
    private function generateRecommendations(array $details): array
    {
        $recommendations = [];

        if ($details['heading_score'] < 15) {
            $recommendations[] = '优化标题层级，确保 H1→H2→H3 逻辑清晰';
        }

        if ($details['paragraph_score'] < 15) {
            $recommendations[] = '控制段落长度在 100-150 字';
        }

        if ($details['data_density_score'] < 15) {
            $recommendations[] = '增加数据支撑和统计数字';
        }

        if ($details['structured_element_score'] < 15) {
            $recommendations[] = '添加对比表格、列表等结构化元素';
        }

        if ($details['conclusion_score'] < 15) {
            $recommendations[] = '突出关键结论，使用加粗和独立成段';
        }

        return $recommendations;
    }

    /**
     * 获取质量等级标签
     */
    private function getQualityLevel(int $score): string
    {
        return match (true) {
            $score >= 80 => '优秀',
            $score >= 60 => '良好',
            $score >= 40 => '一般',
            default => '较差',
        };
    }
}
