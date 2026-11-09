<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\GeoKnowledge;
use App\Services\GeoFlow\GeoKnowledge\GeoKnowledgeService;
use Illuminate\Http\Request;

class GeoKnowledgeController extends Controller
{
    public function __construct(
        private readonly GeoKnowledgeService $service
    ) {}

    /**
     * Display a listing of the knowledge base.
     */
    public function index(Request $request)
    {
        $stats = $this->service->getStats();

        $knowledge = $this->service->search(
            query: $request->get('q'),
            category: $request->get('category'),
            sourceType: $request->get('source_type'),
            minConfidence: $request->has('min_confidence') ? (int) $request->get('min_confidence') : null,
            perPage: 20
        );

        return view('admin.geo-knowledge.index', [
            'knowledge' => $knowledge,
            'stats' => $stats,
            'categories' => GeoKnowledge::getCategoryLabels(),
            'sourceTypes' => GeoKnowledge::getSourceTypeLabels(),
            'currentCategory' => $request->get('category'),
            'currentSourceType' => $request->get('source_type'),
            'currentQuery' => $request->get('q'),
        ]);
    }

    /**
     * Show the form for creating a new knowledge entry.
     */
    public function create()
    {
        return view('admin.geo-knowledge.form', [
            'knowledge' => null,
            'categories' => GeoKnowledge::getCategoryLabels(),
            'sourceTypes' => GeoKnowledge::getSourceTypeLabels(),
        ]);
    }

    /**
     * Store a newly created knowledge entry.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:500',
            'content' => 'required|string',
            'category' => 'required|string|max:50',
            'tags' => 'nullable|string|max:1000',
            'source_type' => 'required|string|max:30',
            'confidence' => 'required|integer|min:0|max:100',
            'source_url' => 'nullable|url|max:1000',
            'related_keywords' => 'nullable|string|max:2000',
            'is_active' => 'boolean',
        ]);

        $this->service->create($validated);

        return redirect()
            ->route('admin.geo-knowledge.index')
            ->with('success', __('admin.geo_knowledge_base.message.create_success'));
    }

    /**
     * Show the form for editing a knowledge entry.
     */
    public function edit(int $id)
    {
        $knowledge = GeoKnowledge::query()->findOrFail($id);

        return view('admin.geo-knowledge.form', [
            'knowledge' => $knowledge,
            'categories' => GeoKnowledge::getCategoryLabels(),
            'sourceTypes' => GeoKnowledge::getSourceTypeLabels(),
        ]);
    }

    /**
     * Update the specified knowledge entry.
     */
    public function update(Request $request, int $id)
    {
        $knowledge = GeoKnowledge::query()->findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:500',
            'content' => 'required|string',
            'category' => 'required|string|max:50',
            'tags' => 'nullable|string|max:1000',
            'source_type' => 'required|string|max:30',
            'confidence' => 'required|integer|min:0|max:100',
            'source_url' => 'nullable|url|max:1000',
            'related_keywords' => 'nullable|string|max:2000',
            'is_active' => 'boolean',
        ]);

        $this->service->update($knowledge, $validated);

        return redirect()
            ->route('admin.geo-knowledge.index')
            ->with('success', __('admin.geo_knowledge_base.message.update_success'));
    }

    /**
     * Display the specified knowledge entry.
     */
    public function show(int $id)
    {
        $knowledge = GeoKnowledge::query()->findOrFail($id);

        return view('admin.geo-knowledge.show', [
            'knowledge' => $knowledge,
            'categories' => GeoKnowledge::getCategoryLabels(),
            'sourceTypes' => GeoKnowledge::getSourceTypeLabels(),
        ]);
    }

    /**
     * Remove the specified knowledge entry.
     */
    public function destroy(int $id)
    {
        $knowledge = GeoKnowledge::query()->findOrFail($id);
        $this->service->delete($knowledge);

        return redirect()
            ->route('admin.geo-knowledge.index')
            ->with('success', __('admin.geo_knowledge_base.message.delete_success'));
    }

    /**
     * Generate smart suggestions for an article
     */
    public function suggestions(Request $request)
    {
        $request->validate([
            'article_id' => 'required|integer|exists:articles,id',
        ]);

        $article = Article::query()->findOrFail($request->input('article_id'));
        $suggestions = $this->service->generateSuggestions($article, 5);
        $geoScore = $this->service->calculateArticleGeoScore($article);

        return response()->json([
            'success' => true,
            'suggestions' => $suggestions,
            'geo_score' => $geoScore,
        ]);
    }

    /**
     * Apply a knowledge suggestion
     */
    public function applySuggestion(Request $request)
    {
        $request->validate([
            'knowledge_id' => 'required|integer|exists:geo_knowledge_base,id',
        ]);

        $this->service->applySuggestion($request->input('knowledge_id'));

        return response()->json([
            'success' => true,
            'message' => '建议已应用',
        ]);
    }
}
