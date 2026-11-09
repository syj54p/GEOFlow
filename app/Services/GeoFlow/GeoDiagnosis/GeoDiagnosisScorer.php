<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis;

use App\Models\GeoDiagnosisSetting;

/**
 * GEO 诊断评分器。
 *
 * 将各检查器的原始分数按维度权重加权汇总为总分（0-100）。
 * 包含传统 GEO 维度和权威性评估维度。
 */
final class GeoDiagnosisScorer
{
    /**
     * 传统 GEO 维度
     */
    private const TRADITIONAL_DIMENSIONS = [
        'content_structure',
        'knowledge_alignment',
        'technical_geo',
        'ai_visibility',
    ];

    /**
     * 权威性维度
     */
    private const AUTHORITY_DIMENSIONS = [
        'domain_authority',
        'content_structure_quality',
        'citation_credibility',
    ];

    /**
     * 计算总分和各维度分数。
     *
     * @param  array<string, list<array{passed: bool, score: int, dimension: string}>>  $checkResults  按维度分组的检查结果
     * @param  GeoDiagnosisSetting  $settings  诊断设置（含权重配置）
     * @return array{
     *     total_score: int,
     *     content_structure_score: int,
     *     knowledge_alignment_score: int,
     *     technical_geo_score: int,
     *     ai_visibility_score: int
     * }
     */
    public function score(array $checkResults, GeoDiagnosisSetting $settings): array
    {
        $dimensionScores = [];

        // 计算传统 GEO 维度分数
        foreach (self::TRADITIONAL_DIMENSIONS as $dim) {
            $results = $checkResults[$dim] ?? [];
            if (empty($results)) {
                $dimensionScores[$dim] = 0;
                continue;
            }

            // 维度内取各检查项分数的平均值
            $scores = array_column($results, 'score');
            $dimensionScores[$dim] = (int) round(array_sum($scores) / count($scores));
        }

        // 按权重计算传统总分
        $weights = $settings->dimension_weights ?? GeoDiagnosisSetting::DEFAULT_WEIGHTS;
        $totalScore = 0;
        foreach ($dimensionScores as $dim => $score) {
            $weight = (float) ($weights[$dim] ?? 0.25);
            $totalScore += $score * $weight;
        }

        return [
            'total_score' => (int) round($totalScore),
            'content_structure_score' => $dimensionScores['content_structure'],
            'knowledge_alignment_score' => $dimensionScores['knowledge_alignment'],
            'technical_geo_score' => $dimensionScores['technical_geo'],
            'ai_visibility_score' => $dimensionScores['ai_visibility'],
        ];
    }

    /**
     * 计算包含权威性的综合评分。
     *
     * @param  array<string, list<array{passed: bool, score: int, dimension: string}>>  $checkResults
     * @param  GeoDiagnosisSetting  $settings
     * @param  int  $authorityScore  权威性评分（0-100）
     * @param  float  $authorityWeight  权威性在总分中的权重（默认 0.3）
     * @return array{
     *     total_score: int,
     *     geo_score: int,
     *     authority_score: int,
     *     content_structure_score: int,
     *     knowledge_alignment_score: int,
     *     technical_geo_score: int,
     *     ai_visibility_score: int
     * }
     */
    public function scoreWithAuthority(
        array $checkResults,
        GeoDiagnosisSetting $settings,
        int $authorityScore,
        float $authorityWeight = 0.3
    ): array {
        // 先计算传统 GEO 分数
        $traditionalScores = $this->score($checkResults, $settings);

        // 计算综合分数：传统 GEO * (1 - 权威性权重) + 权威性 * 权威性权重
        $geoWeight = 1 - $authorityWeight;
        $combinedScore = (int) round(
            $traditionalScores['total_score'] * $geoWeight + $authorityScore * $authorityWeight
        );

        return array_merge($traditionalScores, [
            'total_score' => $combinedScore,
            'geo_score' => $traditionalScores['total_score'],
            'authority_score' => $authorityScore,
        ]);
    }
}
