<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\ContentTemplate;

use App\Models\ContentTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * 内容模板服务
 *
 * 提供模板质量验证、结构完整性检查、Prompt 渲染、模板推荐等功能
 */
class ContentTemplateService
{
    /**
     * 根据类型获取推荐模板
     */
    public function recommendTemplate(string $contentType, ?int $libraryId = null): ?ContentTemplate
    {
        $typeMapping = [
            'review' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'product_review' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'guide' => ContentTemplate::TYPE_BUYING_GUIDE,
            'buying_guide' => ContentTemplate::TYPE_BUYING_GUIDE,
            'comparison' => ContentTemplate::TYPE_COMPARISON,
            'vs' => ContentTemplate::TYPE_COMPARISON,
            'tutorial' => ContentTemplate::TYPE_TUTORIAL,
            'how_to' => ContentTemplate::TYPE_TUTORIAL,
            'faq' => ContentTemplate::TYPE_FAQ,
            'questions' => ContentTemplate::TYPE_FAQ,
            'analysis' => ContentTemplate::TYPE_DEEP_ANALYSIS,
            'deep_dive' => ContentTemplate::TYPE_DEEP_ANALYSIS,
        ];

        $templateType = $typeMapping[strtolower($contentType)] ?? null;

        if ($templateType) {
            return ContentTemplate::ofType($templateType)->active()->first();
        }

        // 默认返回使用最多的模板
        return ContentTemplate::active()->popular()->first();
    }

    /**
     * 验证内容是否符合模板质量标准
     *
     * @return array{score: int, passed: bool, details: array}
     */
    public function validateContentQuality(ContentTemplate $template, string $content): array
    {
        $qualityCriteria = $template->quality_criteria ?? [];
        $details = [];
        $totalScore = 0;
        $maxScore = 0;

        // 1. 字数检查
        $wordCount = $this->countWords($content);
        $minWordCount = $qualityCriteria['min_word_count'] ?? 800;
        $maxScore += 30;
        if ($wordCount >= $minWordCount) {
            $totalScore += 30;
            $details['word_count'] = [
                'passed' => true,
                'actual' => $wordCount,
                'required' => $minWordCount,
            ];
        } else {
            $ratio = $wordCount / $minWordCount;
            $totalScore += (int) (30 * $ratio);
            $details['word_count'] = [
                'passed' => false,
                'actual' => $wordCount,
                'required' => $minWordCount,
                'suggestion' => "建议增加 " . ($minWordCount - $wordCount) . " 字",
            ];
        }

        // 2. 标题结构检查
        $headingStructure = $qualityCriteria['heading_structure'] ?? [];
        $maxScore += 25;
        $headingScore = $this->validateHeadingStructure($content, $headingStructure);
        $totalScore += $headingScore['score'];
        $details['heading_structure'] = $headingScore;

        // 3. 必需元素检查
        $requiredElements = $qualityCriteria['required_elements'] ?? [];
        $maxScore += 25;
        $elementResults = $this->validateRequiredElements($content, $requiredElements);
        $totalScore += $elementResults['score'];
        $details['required_elements'] = $elementResults;

        // 4. 数据密度检查
        $maxScore += 20;
        $dataDensity = $this->assessDataDensity($content);
        if ($dataDensity >= 0.7) {
            $totalScore += 20;
            $details['data_density'] = ['passed' => true, 'density' => $dataDensity];
        } elseif ($dataDensity >= 0.4) {
            $totalScore += (int) (20 * ($dataDensity / 0.7));
            $details['data_density'] = ['passed' => false, 'density' => $dataDensity, 'suggestion' => '建议增加更多数据点、表格或列表'];
        } else {
            $details['data_density'] = ['passed' => false, 'density' => $dataDensity, 'suggestion' => '数据密度较低，建议增加表格、列表、引用等结构化内容'];
        }

        $passed = ($totalScore / $maxScore) >= 0.7;

        return [
            'score' => (int) round(($totalScore / $maxScore) * 100),
            'passed' => $passed,
            'details' => $details,
        ];
    }

    /**
     * 检查模板结构完整性
     */
    public function validateStructureCompleteness(ContentTemplate $template, array $proposedStructure): array
    {
        $requiredStructure = $template->structure ?? [];
        $missing = [];
        $incomplete = [];
        $complete = [];

        foreach ($requiredStructure as $sectionKey => $sectionDef) {
            if (!isset($proposedStructure[$sectionKey])) {
                $missing[] = $sectionKey;
                continue;
            }

            $proposed = $proposedStructure[$sectionKey];

            // 检查元素数量
            if (isset($sectionDef['elements'])) {
                foreach ($sectionDef['elements'] as $elementKey => $elementDef) {
                    $minCount = $elementDef['min_count'] ?? 0;
                    $actualCount = $proposed[$elementKey]['count'] ?? 0;

                    if ($actualCount < $minCount) {
                        $incomplete[] = [
                            'section' => $sectionKey,
                            'element' => $elementKey,
                            'required' => $minCount,
                            'actual' => $actualCount,
                        ];
                    } else {
                        $complete[] = [
                            'section' => $sectionKey,
                            'element' => $elementKey,
                            'count' => $actualCount,
                        ];
                    }
                }
            }
        }

        return [
            'is_complete' => empty($missing) && empty($incomplete),
            'missing_sections' => $missing,
            'incomplete_elements' => $incomplete,
            'complete_elements' => $complete,
            'completeness_score' => $this->calculateCompletenessScore($requiredStructure, $proposedStructure),
        ];
    }

    /**
     * 渲染 Prompt 模板
     */
    public function renderPrompt(ContentTemplate $template, array $variables): string
    {
        $promptTemplate = $template->prompt_template ?? '';

        if (empty($promptTemplate)) {
            return '';
        }

        // 合并默认变量
        $promptVariables = $template->prompt_variables ?? [];
        $mergedVariables = $this->mergeDefaultVariables($promptVariables, $variables);

        // 替换变量占位符
        $rendered = $promptTemplate;
        foreach ($mergedVariables as $key => $value) {
            $placeholder = '{{' . $key . '}}';
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            $rendered = str_replace($placeholder, (string) $value, $rendered);
        }

        return $rendered;
    }

    /**
     * 获取所有活跃模板
     */
    public function getActiveTemplates(): Collection
    {
        return ContentTemplate::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * 按类型分组获取模板
     */
    public function getTemplatesGroupedByType(): Collection
    {
        return $this->getActiveTemplates()->groupBy('type');
    }

    /**
     * 生成模板结构建议
     */
    public function generateStructureSuggestion(ContentTemplate $template, array $context = []): array
    {
        $structure = $template->structure ?? [];
        $suggestion = [];

        foreach ($structure as $sectionKey => $sectionDef) {
            $sectionSuggestion = [
                'key' => $sectionKey,
                'label' => $sectionDef['label'] ?? $sectionKey,
                'type' => $sectionDef['type'] ?? 'text',
                'description' => $sectionDef['description'] ?? '',
                'requirements' => [],
            ];

            // 添加元素要求
            if (isset($sectionDef['elements'])) {
                foreach ($sectionDef['elements'] as $elementKey => $elementDef) {
                    $sectionSuggestion['requirements'][] = [
                        'element' => $elementKey,
                        'type' => $elementDef['type'] ?? 'text',
                        'min_items' => $elementDef['min_count'] ?? 0,
                        'description' => $elementDef['description'] ?? '',
                    ];
                }
            }

            // 根据上下文添加建议
            if (!empty($context['keywords'])) {
                $sectionSuggestion['suggested_keywords'] = $context['keywords'];
            }

            $suggestion[] = $sectionSuggestion;
        }

        return $suggestion;
    }

    /**
     * 统计模板使用次数
     */
    public function recordTemplateUsage(ContentTemplate $template, bool $success = true): void
    {
        $template->incrementUsage($success);
    }

    /**
     * 计算内容字数
     */
    private function countWords(string $content): int
    {
        // 移除 HTML 标签
        $plainText = strip_tags($content);
        // 移除多余空白
        $plainText = preg_replace('/\s+/', ' ', $plainText);
        // 中文字符按字计算，英文按词计算
        $chineseCount = preg_match_all('/[\x{4e00}-\x{9fa5}]/u', $plainText);
        $englishWords = str_word_count(preg_replace('/[\x{4e00}-\x{9fa5}]/u', '', $plainText));

        return $chineseCount + $englishWords;
    }

    /**
     * 验证标题结构
     */
    private function validateHeadingStructure(string $content, array $requirements): array
    {
        $score = 0;
        $maxScore = 0;
        $details = [];

        // 提取标题
        preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/si', $content, $matches, PREG_SET_ORDER);
        $headings = [];
        foreach ($matches as $match) {
            $level = (int) $match[1];
            $text = strip_tags($match[2]);
            $headings[] = ['level' => $level, 'text' => $text];
        }

        // 检查 H1
        $maxScore += 10;
        $h1Count = count(array_filter($headings, fn($h) => $h['level'] === 1));
        if ($h1Count === 1) {
            $score += 10;
            $details['h1'] = ['passed' => true, 'count' => $h1Count];
        } else {
            $details['h1'] = ['passed' => false, 'count' => $h1Count, 'suggestion' => '应该有且仅有 1 个 H1 标题'];
        }

        // 检查 H2 数量
        $minH2 = $requirements['min_h2'] ?? 3;
        $maxScore += 10;
        $h2Count = count(array_filter($headings, fn($h) => $h['level'] === 2));
        if ($h2Count >= $minH2) {
            $score += 10;
            $details['h2'] = ['passed' => true, 'count' => $h2Count];
        } else {
            $score += (int) (10 * ($h2Count / max(1, $minH2)));
            $details['h2'] = ['passed' => false, 'count' => $h2Count, 'required' => $minH2];
        }

        // 检查标题层级
        $maxScore += 5;
        $hasProperHierarchy = $this->validateHeadingHierarchy($headings);
        if ($hasProperHierarchy) {
            $score += 5;
            $details['hierarchy'] = ['passed' => true];
        } else {
            $details['hierarchy'] = ['passed' => false, 'suggestion' => '标题层级应逐级递进（H1 → H2 → H3）'];
        }

        return [
            'score' => $score,
            'max_score' => $maxScore,
            'headings' => $headings,
            'details' => $details,
        ];
    }

    /**
     * 验证标题层级是否正确
     */
    private function validateHeadingHierarchy(array $headings): bool
    {
        if (empty($headings)) {
            return true;
        }

        $prevLevel = 0;
        foreach ($headings as $heading) {
            $level = $heading['level'];
            // 不允许跳过层级（如 H1 直接到 H3）
            if ($level > $prevLevel + 1 && $prevLevel > 0) {
                return false;
            }
            $prevLevel = $level;
        }

        return true;
    }

    /**
     * 验证必需元素
     */
    private function validateRequiredElements(string $content, array $requiredElements): array
    {
        $score = 0;
        $maxScore = count($requiredElements) * 5;
        $details = [];

        foreach ($requiredElements as $element) {
            $found = false;
            $count = 0;

            switch ($element) {
                case 'tables':
                    $count = substr_count(strtolower($content), '<table');
                    $found = $count > 0;
                    break;
                case 'lists':
                    $count = substr_count(strtolower($content), '<ul') + substr_count(strtolower($content), '<ol');
                    $found = $count > 0;
                    break;
                case 'images':
                    $count = substr_count(strtolower($content), '<img');
                    $found = $count > 0;
                    break;
                case 'data_points':
                    // 检查数字、百分比、统计数据
                    preg_match_all('/\d+[%％]?|\d+\.\d+/', $content, $matches);
                    $count = count($matches[0] ?? []);
                    $found = $count >= 3;
                    break;
                case 'quotes':
                    $count = substr_count($content, '<blockquote');
                    $found = $count > 0;
                    break;
                case 'code':
                    $count = substr_count(strtolower($content), '<code');
                    $found = $count > 0;
                    break;
                default:
                    $found = true;
                    break;
            }

            if ($found) {
                $score += 5;
            }

            $details[$element] = [
                'found' => $found,
                'count' => $count,
            ];
        }

        return [
            'score' => $score,
            'max_score' => $maxScore,
            'details' => $details,
        ];
    }

    /**
     * 评估数据密度
     */
    private function assessDataDensity(string $content): float
    {
        $wordCount = $this->countWords($content);
        if ($wordCount === 0) {
            return 0.0;
        }

        // 计算结构化元素数量
        $tables = substr_count(strtolower($content), '<table');
        $lists = substr_count(strtolower($content), '<ul') + substr_count(strtolower($content), '<ol');
        $images = substr_count(strtolower($content), '<img');

        // 计算数据点
        preg_match_all('/\d+[%％]?|\d+\.\d+/', $content, $matches);
        $dataPoints = count($matches[0] ?? []);

        // 计算引用
        $quotes = substr_count($content, '<blockquote');

        // 综合评分（每 100 字有多少结构化元素）
        $structuralElements = ($tables * 3) + ($lists * 2) + $images + ($dataPoints * 0.5) + ($quotes * 2);
        $density = $structuralElements / ($wordCount / 100);

        // 归一化到 0-1
        return min(1.0, $density / 5);
    }

    /**
     * 计算结构完整性分数
     */
    private function calculateCompletenessScore(array $required, array $proposed): float
    {
        $totalRequired = 0;
        $totalFulfilled = 0;

        foreach ($required as $sectionKey => $sectionDef) {
            if (isset($sectionDef['elements'])) {
                foreach ($sectionDef['elements'] as $elementKey => $elementDef) {
                    $minCount = $elementDef['min_count'] ?? 0;
                    $totalRequired += $minCount;

                    $actualCount = $proposed[$sectionKey][$elementKey]['count'] ?? 0;
                    $totalFulfilled += min($actualCount, $minCount);
                }
            }
        }

        if ($totalRequired === 0) {
            return 1.0;
        }

        return $totalFulfilled / $totalRequired;
    }

    /**
     * 合并默认变量
     */
    private function mergeDefaultVariables(array $promptVariables, array $userVariables): array
    {
        $merged = [];

        foreach ($promptVariables as $key => $varDef) {
            if (isset($userVariables[$key])) {
                $merged[$key] = $userVariables[$key];
            } elseif (isset($varDef['default'])) {
                $merged[$key] = $varDef['default'];
            } else {
                $merged[$key] = '';
            }
        }

        // 添加用户提供的额外变量
        foreach ($userVariables as $key => $value) {
            if (!isset($merged[$key])) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }
}
