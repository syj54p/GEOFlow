<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GeoVerificationReport;
use App\Services\GeoFlow\GeoVerificationReport\GeoVerificationReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GeoVerificationReportController extends Controller
{
    private GeoVerificationReportService $reportService;

    public function __construct(GeoVerificationReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    /**
     * 报告列表
     */
    public function index(Request $request): View
    {
        $status = $request->get('status');

        $query = GeoVerificationReport::query();

        if ($status) {
            $query->ofStatus($status);
        }

        $reports = $query->with('article')
            ->orderByDesc('created_at')
            ->paginate(20);

        $stats = $this->reportService->getReportStats();

        return view('admin.geo-verification-reports.index', [
            'reports' => $reports,
            'stats' => $stats,
            'currentStatus' => $status,
            'statuses' => GeoVerificationReport::getStatuses(),
        ]);
    }

    /**
     * 生成报告
     */
    public function generate(Request $request, int $articleId): JsonResponse
    {
        try {
            $report = $this->reportService->generateReport($articleId, $request->user()->name ?? 'admin');

            return response()->json([
                'success' => true,
                'message' => '报告生成成功',
                'data' => [
                    'id' => $report->id,
                    'overall_score' => $report->overall_score,
                    'status' => $report->status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '报告生成失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 查看报告详情
     */
    public function show(int $reportId): View
    {
        $report = GeoVerificationReport::query()
            ->with('article')
            ->findOrFail($reportId);

        return view('admin.geo-verification-reports.show', [
            'report' => $report,
        ]);
    }

    /**
     * 导出报告 HTML
     */
    public function exportHtml(int $reportId): JsonResponse
    {
        $report = GeoVerificationReport::query()->findOrFail($reportId);

        if (!$report->report_html) {
            return response()->json([
                'success' => false,
                'message' => '报告内容为空',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'html' => $report->report_html,
                'filename' => "geo-report-{$report->article_id}-{$report->id}.html",
            ],
        ]);
    }

    /**
     * 删除报告
     */
    public function destroy(int $reportId): RedirectResponse
    {
        $report = GeoVerificationReport::query()->findOrFail($reportId);
        $report->delete();

        return redirect()
            ->route('admin.geo-verification-reports.index')
            ->with('success', '报告已删除');
    }

    /**
     * 批量生成报告
     */
    public function batchGenerate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'article_ids' => 'required|array|min:1',
            'article_ids.*' => 'integer|exists:articles,id',
        ]);

        $results = [
            'success' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        foreach ($validated['article_ids'] as $articleId) {
            try {
                $this->reportService->generateReport($articleId, $request->user()->name ?? 'admin');
                $results['success']++;
            } catch (\Exception $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'article_id' => $articleId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'message' => "批量生成完成：成功 {$results['success']} 个，失败 {$results['failed']} 个",
            'data' => $results,
        ]);
    }
}
