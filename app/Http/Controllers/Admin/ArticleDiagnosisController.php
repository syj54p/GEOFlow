<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\GeoDiagnosisRun;
use App\Services\GeoFlow\GeoDiagnosis\GeoDiagnosisOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 文章诊断控制器
 *
 * 处理文章级 GEO 诊断的运行、查询和历史记录。
 */
class ArticleDiagnosisController extends Controller
{
    public function __construct(
        private readonly GeoDiagnosisOrchestrator $orchestrator,
    ) {}

    /**
     * 运行文章诊断
     */
    public function run(Request $request, int $articleId): JsonResponse
    {
        $article = Article::query()->whereKey($articleId)->firstOrFail();

        // 检查是否有正在运行的诊断
        $runningDiagnosis = GeoDiagnosisRun::query()
            ->where('article_id', $article->id)
            ->where('status', GeoDiagnosisRun::STATUS_RUNNING)
            ->exists();

        if ($runningDiagnosis) {
            return response()->json([
                'error' => [
                    'code' => 'diagnosis_running',
                    'message' => '该文章已有诊断任务在运行中，请等待完成',
                ],
            ], 409);
        }

        $adminId = $request->user()?->id;
        $context = [
            'site_id' => $request->input('site_id'),
        ];

        $run = $this->orchestrator->runDiagnosis($article, $adminId ? (int) $adminId : null, $context);

        return response()->json([
            'data' => [
                'run_id' => $run->id,
                'status' => $run->status,
                'total_score' => $run->total_score,
                'content_structure_score' => $run->content_structure_score,
                'knowledge_alignment_score' => $run->knowledge_alignment_score,
                'technical_geo_score' => $run->technical_geo_score,
                'ai_visibility_score' => $run->ai_visibility_score,
                'authority_score' => $run->authority_score,
                'authority_level' => $run->authority_level,
                'authority_level_label' => $run->authority_level_label,
                'domain_authority_score' => $run->domain_authority_score,
                'content_structure_quality_score' => $run->content_structure_quality_score,
                'citation_credibility_score' => $run->citation_credibility_score,
                'citation_potential' => $run->citation_potential,
                'grade' => $run->grade,
                'grade_label' => $run->grade_label,
                'findings' => $run->findings,
                'recommendations' => $run->recommendations,
                'completed_at' => $run->completed_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * 获取文章最新诊断结果
     */
    public function latest(Request $request, int $articleId): JsonResponse
    {
        $article = Article::query()->whereKey($articleId)->firstOrFail();
        $siteId = $request->input('site_id') !== null ? (int) $request->input('site_id') : null;
        $run = $this->orchestrator->getLatestDiagnosis($article, $siteId);

        if ($run === null) {
            return response()->json([
                'data' => null,
                'meta' => ['message' => '该文章尚未运行过 GEO 诊断'],
            ]);
        }

        return response()->json([
            'data' => [
                'run_id' => $run->id,
                'status' => $run->status,
                'total_score' => $run->total_score,
                'content_structure_score' => $run->content_structure_score,
                'knowledge_alignment_score' => $run->knowledge_alignment_score,
                'technical_geo_score' => $run->technical_geo_score,
                'ai_visibility_score' => $run->ai_visibility_score,
                'authority_score' => $run->authority_score,
                'authority_level' => $run->authority_level,
                'authority_level_label' => $run->authority_level_label,
                'domain_authority_score' => $run->domain_authority_score,
                'content_structure_quality_score' => $run->content_structure_quality_score,
                'citation_credibility_score' => $run->citation_credibility_score,
                'citation_potential' => $run->citation_potential,
                'grade' => $run->grade,
                'grade_label' => $run->grade_label,
                'findings' => $run->findings,
                'recommendations' => $run->recommendations,
                'completed_at' => $run->completed_at?->toIso8601String(),
                'created_at' => $run->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * 获取文章诊断历史
     */
    public function history(Request $request, int $articleId): JsonResponse
    {
        $article = Article::query()->whereKey($articleId)->firstOrFail();

        $perPage = (int) $request->input('per_page', 10);
        $perPage = min(max($perPage, 1), 50);

        $siteId = $request->input('site_id') !== null ? (int) $request->input('site_id') : null;

        $query = $article->geoDiagnosisRuns()
            ->completed()
            ->when($siteId !== null, fn ($q) => $q->where('site_id', $siteId))
            ->latestFirst();

        $runs = $query->paginate($perPage);

        return response()->json([
            'data' => [
                'items' => $runs->map(fn(GeoDiagnosisRun $run) => [
                    'run_id' => $run->id,
                    'total_score' => $run->total_score,
                    'content_structure_score' => $run->content_structure_score,
                    'knowledge_alignment_score' => $run->knowledge_alignment_score,
                    'technical_geo_score' => $run->technical_geo_score,
                    'ai_visibility_score' => $run->ai_visibility_score,
                    'authority_score' => $run->authority_score,
                    'authority_level' => $run->authority_level,
                    'authority_level_label' => $run->authority_level_label,
                    'domain_authority_score' => $run->domain_authority_score,
                    'content_structure_quality_score' => $run->content_structure_quality_score,
                    'citation_credibility_score' => $run->citation_credibility_score,
                    'citation_potential' => $run->citation_potential,
                    'grade' => $run->grade,
                    'grade_label' => $run->grade_label,
                    'completed_at' => $run->completed_at?->toIso8601String(),
                ]),
                'pagination' => [
                    'page' => $runs->currentPage(),
                    'last_page' => $runs->lastPage(),
                    'total' => $runs->total(),
                ],
            ],
        ]);
    }

    /**
     * 批量快速评估（仅权威性三维评分，不跑全量诊断）
     *
     * POST /articles/geo-diagnosis/batch-quick-assess
     */
    public function batchQuickAssess(Request $request): JsonResponse
    {
        $request->validate([
            'article_ids' => 'required|array|min:1|max:50',
            'article_ids.*' => 'integer|exists:articles,id',
        ]);

        $articleIds = $request->input('article_ids');
        $siteId = $request->input('site_id');

        $articles = Article::query()
            ->whereIn('id', $articleIds)
            ->with('latestGeoDiagnosisRun')
            ->get();

        $results = $articles->map(function (Article $article) use ($siteId) {
            $run = $article->latestGeoDiagnosisRun;

            if ($run === null || $run->status !== 'completed') {
                return [
                    'article_id' => $article->id,
                    'title' => $article->title,
                    'status' => 'no_diagnosis',
                    'authority_score' => null,
                    'authority_level' => null,
                    'authority_level_label' => null,
                    'domain_authority_score' => null,
                    'content_structure_quality_score' => null,
                    'citation_credibility_score' => null,
                    'citation_potential' => null,
                    'grade' => null,
                    'grade_label' => null,
                    'message' => '该文章尚未运行过诊断，请先运行完整诊断',
                ];
            }

            return [
                'article_id' => $article->id,
                'title' => $article->title,
                'status' => 'assessed',
                'authority_score' => $run->authority_score,
                'authority_level' => $run->authority_level,
                'authority_level_label' => $run->authority_level_label,
                'domain_authority_score' => $run->domain_authority_score,
                'content_structure_quality_score' => $run->content_structure_quality_score,
                'citation_credibility_score' => $run->citation_credibility_score,
                'citation_potential' => $run->citation_potential,
                'grade' => $run->grade,
                'grade_label' => $run->grade_label,
                'total_score' => $run->total_score,
                'recommendations_count' => is_array($run->recommendations) ? count($run->recommendations) : 0,
                'priority_tiers' => $this->extractPriorityTiers($run->recommendations),
                'completed_at' => $run->completed_at?->toIso8601String(),
            ];
        });

        // 汇总统计
        $assessed = $results->filter(fn ($r) => $r['status'] === 'assessed');
        $summary = [
            'total' => $articles->count(),
            'assessed' => $assessed->count(),
            'no_diagnosis' => $results->count() - $assessed->count(),
            'avg_authority_score' => $assessed->avg('authority_score') !== null
                ? round($assessed->avg('authority_score'), 1) : null,
            'authority_distribution' => [
                'high' => $assessed->where('authority_level', 'high')->count(),
                'medium' => $assessed->where('authority_level', 'medium')->count(),
                'low' => $assessed->where('authority_level', 'low')->count(),
            ],
        ];

        return response()->json([
            'data' => [
                'items' => $results->values(),
                'summary' => $summary,
            ],
        ]);
    }

    /**
     * 从建议列表中提取优先级分层统计。
     */
    private function extractPriorityTiers(?array $recommendations): array
    {
        if (!is_array($recommendations)) {
            return ['p0' => 0, 'p1' => 0, 'p2' => 0];
        }

        $tiers = ['p0' => 0, 'p1' => 0, 'p2' => 0];
        foreach ($recommendations as $rec) {
            $tier = $rec['priority_tier'] ?? 'p2';
            if (isset($tiers[$tier])) {
                $tiers[$tier]++;
            }
        }

        return $tiers;
    }
}
