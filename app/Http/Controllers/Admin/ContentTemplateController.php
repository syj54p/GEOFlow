<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentTemplate;
use App\Services\GeoFlow\ContentTemplate\ContentTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ContentTemplateController extends Controller
{
    private ContentTemplateService $templateService;

    public function __construct(ContentTemplateService $templateService)
    {
        $this->templateService = $templateService;
    }

    /**
     * 模板列表页
     */
    public function index(Request $request): View
    {
        $type = $request->get('type');
        $query = ContentTemplate::query();

        if ($type) {
            $query->where('type', $type);
        }

        $templates = $query->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20);

        $typeCounts = ContentTemplate::selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type')
            ->toArray();

        return view('admin.content-templates.index', [
            'templates' => $templates,
            'currentType' => $type,
            'typeCounts' => $typeCounts,
            'typeLabels' => ContentTemplate::getTypeLabels(),
        ]);
    }

    /**
     * 创建模板页
     */
    public function create(): View
    {
        return view('admin.content-templates.form', [
            'template' => null,
            'types' => ContentTemplate::getTypeLabels(),
        ]);
    }

    /**
     * 存储新模板
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'type' => 'required|string|in:' . implode(',', array_keys(ContentTemplate::getTypeLabels())),
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:50',
            'structure' => 'nullable|array',
            'geo_optimization_rules' => 'nullable|array',
            'quality_criteria' => 'nullable|array',
            'prompt_template' => 'nullable|string',
            'prompt_variables' => 'nullable|array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ]);

        $validated['created_by'] = $request->user()->id ?? null;
        $validated['structure'] = $validated['structure'] ?? [];
        $validated['geo_optimization_rules'] = $validated['geo_optimization_rules'] ?? [];
        $validated['quality_criteria'] = $validated['quality_criteria'] ?? [];
        $validated['prompt_variables'] = $validated['prompt_variables'] ?? [];

        ContentTemplate::create($validated);

        return redirect()
            ->route('admin.content-templates.index')
            ->with('success', __('admin.content_templates.message.create_success'));
    }

    /**
     * 编辑模板页
     */
    public function edit(int $id): View
    {
        $template = ContentTemplate::findOrFail($id);

        return view('admin.content-templates.form', [
            'template' => $template,
            'types' => ContentTemplate::getTypeLabels(),
        ]);
    }

    /**
     * 更新模板
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $template = ContentTemplate::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'type' => 'required|string|in:' . implode(',', array_keys(ContentTemplate::getTypeLabels())),
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:50',
            'structure' => 'nullable|array',
            'geo_optimization_rules' => 'nullable|array',
            'quality_criteria' => 'nullable|array',
            'prompt_template' => 'nullable|string',
            'prompt_variables' => 'nullable|array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ]);

        $validated['updated_by'] = $request->user()->id ?? null;
        $validated['structure'] = $validated['structure'] ?? [];
        $validated['geo_optimization_rules'] = $validated['geo_optimization_rules'] ?? [];
        $validated['quality_criteria'] = $validated['quality_criteria'] ?? [];
        $validated['prompt_variables'] = $validated['prompt_variables'] ?? [];

        $template->update($validated);

        return redirect()
            ->route('admin.content-templates.index')
            ->with('success', __('admin.content_templates.message.update_success'));
    }

    /**
     * 删除模板
     */
    public function destroy(int $id): RedirectResponse
    {
        $template = ContentTemplate::findOrFail($id);

        if ($template->is_system) {
            return redirect()
                ->route('admin.content-templates.index')
                ->with('error', __('admin.content_templates.error.cannot_delete_system'));
        }

        $template->delete();

        return redirect()
            ->route('admin.content-templates.index')
            ->with('success', __('admin.content_templates.message.delete_success'));
    }

    /**
     * 预览模板详情
     */
    public function show(int $id): View
    {
        $template = ContentTemplate::findOrFail($id);

        return view('admin.content-templates.show', [
            'template' => $template,
        ]);
    }

    /**
     * 应用模板到文章（预览页）
     */
    public function applyToArticle(int $templateId, Request $request): View
    {
        $template = ContentTemplate::findOrFail($templateId);
        $articleId = $request->get('article_id');

        $structureSuggestion = $this->templateService->generateStructureSuggestion($template, [
            'keywords' => $request->get('keywords', []),
        ]);

        return view('admin.content-templates.apply', [
            'template' => $template,
            'articleId' => $articleId,
            'structureSuggestion' => $structureSuggestion,
        ]);
    }

    /**
     * 验证内容质量
     */
    public function validateQuality(Request $request, int $templateId): JsonResponse
    {
        $template = ContentTemplate::findOrFail($templateId);
        $content = $request->input('content', '');

        if (empty($content)) {
            return response()->json([
                'success' => false,
                'message' => __('admin.content_templates.error.empty_content'),
            ], 400);
        }

        $result = $this->templateService->validateContentQuality($template, $content);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * 渲染 Prompt
     */
    public function renderPrompt(Request $request, int $templateId): JsonResponse
    {
        $template = ContentTemplate::findOrFail($templateId);
        $variables = $request->input('variables', []);

        $prompt = $this->templateService->renderPrompt($template, $variables);

        return response()->json([
            'success' => true,
            'data' => [
                'prompt' => $prompt,
                'template_name' => $template->name,
                'template_type' => $template->type,
            ],
        ]);
    }

    /**
     * 获取推荐模板
     */
    public function recommend(Request $request): JsonResponse
    {
        $contentType = $request->get('content_type', '');
        $libraryId = $request->get('library_id');

        $template = $this->templateService->recommendTemplate($contentType, $libraryId ? (int) $libraryId : null);

        if (!$template) {
            return response()->json([
                'success' => false,
                'message' => __('admin.content_templates.error.no_recommendation'),
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $template->id,
                'name' => $template->name,
                'type' => $template->type,
                'type_label' => $template->type_label,
                'description' => $template->description,
            ],
        ]);
    }

    /**
     * 批量启用/禁用模板
     */
    public function batchToggle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:content_templates,id',
            'is_active' => 'required|boolean',
        ]);

        $count = ContentTemplate::whereIn('id', $validated['ids'])
            ->where('is_system', false)
            ->update(['is_active' => $validated['is_active']]);

        return response()->json([
            'success' => true,
            'message' => __('admin.content_templates.message.batch_toggle_success', ['count' => $count]),
            'data' => ['updated' => $count],
        ]);
    }

    /**
     * 排序模板
     */
    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order' => 'required|array',
            'order.*' => 'integer|exists:content_templates,id',
        ]);

        foreach ($validated['order'] as $index => $templateId) {
            ContentTemplate::where('id', $templateId)->update(['sort_order' => $index + 1]);
        }

        return response()->json([
            'success' => true,
            'message' => __('admin.content_templates.message.reorder_success'),
        ]);
    }
}
