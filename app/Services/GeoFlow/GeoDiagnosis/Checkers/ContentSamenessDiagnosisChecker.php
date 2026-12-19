<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\ContentSamenessChecker;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * CS-05: 跨页模板同质化与 AI 废话开头检测
 *
 * 防止批量生成的内容退化为"换词不换骨架"的模板页（Scaled Content Abuse），
 * 并检查首段是否以低信息密度的 AI 套话开头。
 */
final class ContentSamenessDiagnosisChecker implements DiagnosisCheckerInterface
{
    public function __construct(
        private readonly ContentSamenessChecker $checker = new ContentSamenessChecker(),
    ) {}

    public function checkId(): string
    {
        return 'CS-05';
    }

    public function dimension(): string
    {
        return 'content_structure';
    }

    public function defaultSeverity(): string
    {
        return 'high';
    }

    public function check(Article $article, array $context = []): array
    {
        $report = $this->checker->evaluate($article);
        $pct = round($report['max_similarity'] * 100, 1);

        if ($report['risk_level'] === 'fail') {
            $peerRef = $report['most_similar_title']
                ? "《{$report['most_similar_title']}》（ID: {$report['most_similar_article_id']}）"
                : '同批次其他文章';

            return [
                'passed' => false,
                'score' => 25,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '检测到高风险批量模板同质化',
                    'description' => "与{$peerRef}的骨架相似度高达 {$pct}%（>= 72% 警戒线），存在批量低质内容惩罚风险",
                    'severity' => 'high',
                    'dimension' => $this->dimension(),
                    'details' => $report,
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '重构大纲并注入独占一手证据',
                    'description' => '避免仅替换行业词或城市名批量套模板，需重写 H2 结构并补充独有实测数据或案例',
                    'impact_score' => 8,
                    'fix_guide' => '调整段落顺序与 H2 提问角度，每篇至少嵌入 1 组该选题独有的对比表格、错误日志或一线数据',
                    'auto_fixable' => false,
                ],
            ];
        }

        if ($report['risk_level'] === 'warn' || $report['has_throat_clearing_intro']) {
            $reasons = [];
            if ($report['risk_level'] === 'warn') {
                $reasons[] = "跨页骨架相似度为 {$pct}%（55%~72% 预警区间）";
            }
            if ($report['has_throat_clearing_intro']) {
                $reasons[] = '首段包含常见 AI 套话开头（'.$report['matched_intro_phrase'].'）';
            }

            return [
                'passed' => true,
                'score' => 70,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '存在轻度模板化或 AI 套话开头',
                    'description' => implode('；', $reasons),
                    'severity' => 'low',
                    'dimension' => $this->dimension(),
                    'details' => $report,
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '删去套话开头并增强段落差异度',
                    'description' => '首句应直接给出核心结论或实测数字，提升 RAG 段落信息密度',
                    'impact_score' => 4,
                    'fix_guide' => '删除首段"在当今快速发展…"等铺垫句，改为一句直击结论的判断句',
                    'auto_fixable' => true,
                ],
            ];
        }

        return [
            'passed' => true,
            'score' => 100,
            'finding' => [
                'id' => $this->checkId(),
                'title' => '内容原创骨架与首段信息密度良好',
                'description' => "与同批次文章最高骨架相似度仅 {$pct}%，且无常见 AI 套话开头",
                'severity' => 'info',
                'dimension' => $this->dimension(),
                'details' => $report,
            ],
            'recommendation' => null,
        ];
    }
}
