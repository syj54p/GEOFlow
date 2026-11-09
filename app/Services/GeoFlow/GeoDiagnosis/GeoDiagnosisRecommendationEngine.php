<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis;

/**
 * GEO 诊断建议引擎。
 *
 * 汇总所有检查项的 findings 和 recommendations，
 * 按严重度和影响分数排序，输出最终建议清单。
 */
final class GeoDiagnosisRecommendationEngine
{
    /**
     * 汇总并排序建议，按 P0/P1/P2 优先级分层。
     *
     * 分层规则（对齐 GEO 快速检测指南）：
     *  - P0（立即优化）：severity = high 或 impact_score ≥ 8
     *  - P1（近期优化）：severity = medium 或 impact_score ≥ 5
     *  - P2（可选优化）：其余
     *
     * @param  list<array{finding: array, recommendation: array|null}>  $checkOutputs  各检查项输出
     * @return array{findings: list<array>, recommendations: list<array>, priority_tiers: array{p0: list<array>, p1: list<array>, p2: list<array>}}
     */
    public function compile(array $checkOutputs): array
    {
        $findings = [];
        $recommendations = [];

        foreach ($checkOutputs as $output) {
            $findings[] = $output['finding'];

            if ($output['recommendation'] !== null) {
                $recommendations[] = $this->assignPriorityTier($output['recommendation']);
            }
        }

        // 先按 priority_tier 升序（P0 → P1 → P2），再按 impact_score 降序，最后按严重度排序
        $severityOrder = ['high' => 0, 'medium' => 1, 'low' => 2, 'info' => 3];
        $tierOrder = ['p0' => 0, 'p1' => 1, 'p2' => 2];
        usort($recommendations, function ($a, $b) use ($severityOrder, $tierOrder) {
            // 1) priority_tier 升序
            $tierDiff = ($tierOrder[$a['priority_tier'] ?? 'p2'] ?? 2) - ($tierOrder[$b['priority_tier'] ?? 'p2'] ?? 2);
            if ($tierDiff !== 0) {
                return $tierDiff;
            }
            // 2) impact_score 降序
            $scoreDiff = ($b['impact_score'] ?? 0) - ($a['impact_score'] ?? 0);
            if ($scoreDiff !== 0) {
                return $scoreDiff;
            }
            // 3) severity 升序
            $aSev = $severityOrder[$a['severity'] ?? 'low'] ?? 2;
            $bSev = $severityOrder[$b['severity'] ?? 'low'] ?? 2;
            return $aSev - $bSev;
        });

        // 按 tier 分组
        $tiers = ['p0' => [], 'p1' => [], 'p2' => []];
        foreach ($recommendations as $rec) {
            $tier = $rec['priority_tier'] ?? 'p2';
            $tiers[$tier][] = $rec;
        }

        return [
            'findings' => $findings,
            'recommendations' => $recommendations,
            'priority_tiers' => $tiers,
        ];
    }

    /**
     * 根据 severity 和 impact_score 为建议分配优先级层级。
     */
    private function assignPriorityTier(array $recommendation): array
    {
        $severity = $recommendation['severity'] ?? 'low';
        $impactScore = (int) ($recommendation['impact_score'] ?? 0);

        if ($severity === 'high' || $impactScore >= 8) {
            $recommendation['priority_tier'] = 'p0';
            $recommendation['priority_label'] = '立即优化';
        } elseif ($severity === 'medium' || $impactScore >= 5) {
            $recommendation['priority_tier'] = 'p1';
            $recommendation['priority_label'] = '近期优化';
        } else {
            $recommendation['priority_tier'] = 'p2';
            $recommendation['priority_label'] = '可选优化';
        }

        return $recommendation;
    }
}
