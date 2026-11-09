<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CitationVerification;
use App\Services\GeoFlow\CitationVerification\CitationVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CitationVerificationController extends Controller
{
    private CitationVerificationService $verificationService;

    public function __construct(CitationVerificationService $verificationService)
    {
        $this->verificationService = $verificationService;
    }

    /**
     * 文章的引用验证列表
     */
    public function index(Request $request, int $articleId): View
    {
        $status = $request->get('status');
        $result = $request->get('result');

        $query = CitationVerification::query()->ofArticle($articleId);

        if ($status) {
            $query->ofStatus($status);
        }

        if ($result) {
            $query->ofResult($result);
        }

        $verifications = $query->orderBy('created_at', 'desc')->paginate(20);

        $stats = $this->verificationService->getArticleCitationStats($articleId);

        return view('admin.citation-verifications.index', [
            'articleId' => $articleId,
            'verifications' => $verifications,
            'stats' => $stats,
            'currentStatus' => $status,
            'currentResult' => $result,
            'statuses' => CitationVerification::getStatuses(),
            'results' => CitationVerification::getResults(),
        ]);
    }

    /**
     * 创建引用验证任务
     */
    public function createTasks(Request $request, int $articleId): JsonResponse
    {
        try {
            $verifications = $this->verificationService->createVerificationTasks($articleId);

            return response()->json([
                'success' => true,
                'message' => "成功创建 {$verifications->count()} 个验证任务",
                'data' => [
                    'count' => $verifications->count(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '创建验证任务失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 验证单个引用
     */
    public function verify(Request $request, int $verificationId): JsonResponse
    {
        try {
            $verification = $this->verificationService->verifyCitation($verificationId);

            return response()->json([
                'success' => true,
                'message' => '验证完成',
                'data' => [
                    'id' => $verification->id,
                    'status' => $verification->verification_status,
                    'result' => $verification->verification_result,
                    'score' => $verification->verification_score,
                    'feedback' => $verification->verification_feedback,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '验证失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 批量验证文章的所有待验证引用
     */
    public function verifyAll(Request $request, int $articleId): JsonResponse
    {
        try {
            $stats = $this->verificationService->verifyAllCitations($articleId);

            return response()->json([
                'success' => true,
                'message' => '批量验证完成',
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '批量验证失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 获取验证详情
     */
    public function show(int $verificationId): View
    {
        $verification = CitationVerification::query()->findOrFail($verificationId);

        return view('admin.citation-verifications.show', [
            'verification' => $verification,
        ]);
    }

    /**
     * 删除验证记录
     */
    public function destroy(int $verificationId): RedirectResponse
    {
        $verification = CitationVerification::query()->findOrFail($verificationId);
        $articleId = $verification->article_id;

        $verification->delete();

        return redirect()
            ->route('admin.citation-verifications.index', $articleId)
            ->with('success', '验证记录已删除');
    }

    /**
     * 重新验证
     */
    public function retry(int $verificationId): JsonResponse
    {
        try {
            $verification = CitationVerification::query()->findOrFail($verificationId);

            // 重置状态
            $verification->update([
                'verification_status' => CitationVerification::STATUS_PENDING,
                'verification_result' => null,
                'verification_score' => null,
                'verification_feedback' => null,
                'verification_details' => null,
                'error_message' => null,
                'verified_at' => null,
            ]);

            // 重新验证
            $verification = $this->verificationService->verifyCitation($verificationId);

            return response()->json([
                'success' => true,
                'message' => '重新验证完成',
                'data' => [
                    'id' => $verification->id,
                    'status' => $verification->verification_status,
                    'result' => $verification->verification_result,
                    'score' => $verification->verification_score,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '重新验证失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 获取验证统计
     */
    public function stats(int $articleId): JsonResponse
    {
        $stats = $this->verificationService->getArticleCitationStats($articleId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
