<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis;

use App\Models\GeoDiagnosisSetting;

/**
 * 权威性评分器。
 *
 * 基于三维权威性评估框架计算权威性得分：
 * - 域名权威性 (Domain Authority): 35%
 * - 内容结构质量 (Content Structure Quality): 35%
 * - 引用可信度 (Citation Credibility): 30%
 *
 * @see https://github.com/openclaw/skills/commit/40a9d7fb56350d253692ab270e89ac0bc33a6b74
 */
final class AuthorityScorer
{
    /**
     * 权威性维度权重配置
     */
    private const DIMENSION_WEIGHTS = [
        'domain_authority' => 0.35,
        'content_structure_quality' => 0.35,
        'citation_credibility' => 0.30,
    ];

    /**
     * 权威性等级划分
     */
    private const AUTHORITY_LEVELS = [
        'high' => ['min' => 70, 'max' => 100, 'label' => '高权威性', 'citation_potential' => '极高'],
        'medium' => ['min' => 40, 'max' => 69, 'label' => '中等权威性', 'citation_potential' => '中等'],
        'low' => ['min' => 0, 'max' => 39, 'label' => '低权威性', 'citation_potential' => '低'],
    ];

    /**
     * 计算权威性评分。
     *
     * @param  array<string, list<array{passed: bool, score: int, dimension: string}>>  $checkResults  按维度分组的检查结果
     * @return array{
     *     authority_score: int,
     *     authority_level: string,
     *     authority_level_label: string,
     *     domain_authority_score: int,
     *     content_structure_quality_score: int,
     *     citation_credibility_score: int,
     *     citation_potential: string
     * }
     */
    public function score(array $checkResults): array
    {
        $dimensionScores = [];

        // 计算各权威性维度分数
        foreach (array_keys(self::DIMENSION_WEIGHTS) as $dim) {
            $results = $checkResults[$dim] ?? [];
            if (empty($results)) {
                $dimensionScores[$dim] = 0;
                continue;
            }

            // 维度内取各检查项分数的平均值
            $scores = array_column($results, 'score');
            $dimensionScores[$dim] = (int) round(array_sum($scores) / count($scores));
        }

        // 按权重计算权威性总分
        $authorityScore = 0;
        foreach ($dimensionScores as $dim => $score) {
            $weight = self::DIMENSION_WEIGHTS[$dim];
            $authorityScore += $score * $weight;
        }
        $authorityScore = (int) round($authorityScore);

        // 确定权威性等级
        $level = $this->determineLevel($authorityScore);

        return [
            'authority_score' => $authorityScore,
            'authority_level' => $level['key'],
            'authority_level_label' => $level['label'],
            'domain_authority_score' => $dimensionScores['domain_authority'],
            'content_structure_quality_score' => $dimensionScores['content_structure_quality'],
            'citation_credibility_score' => $dimensionScores['citation_credibility'],
            'citation_potential' => $level['citation_potential'],
        ];
    }

    /**
     * 确定权威性等级。
     *
     * @return array{key: string, label: string, citation_potential: string}
     */
    private function determineLevel(int $score): array
    {
        foreach (self::AUTHORITY_LEVELS as $key => $config) {
            if ($score >= $config['min'] && $score <= $config['max']) {
                return array_merge(['key' => $key], $config);
            }
        }

        // 默认返回低等级
        return array_merge(['key' => 'low'], self::AUTHORITY_LEVELS['low']);
    }

    /**
     * 获取权威性维度权重配置。
     *
     * @return array<string, float>
     */
    public static function getDimensionWeights(): array
    {
        return self::DIMENSION_WEIGHTS;
    }

    /**
     * 获取权威性等级配置。
     *
     * @return array<string, array{min: int, max: int, label: string, citation_potential: string}>
     */
    public static function getAuthorityLevels(): array
    {
        return self::AUTHORITY_LEVELS;
    }
}
