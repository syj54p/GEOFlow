<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoFlow\GeoKnowledge;

use App\Models\GeoKnowledge;
use App\Services\GeoFlow\GeoKnowledge\GeoKnowledgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoKnowledgeServiceTest extends TestCase
{
    use RefreshDatabase;

    private GeoKnowledgeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(GeoKnowledgeService::class);
    }

    public function test_create_knowledge_entry(): void
    {
        $knowledge = $this->service->create([
            'title' => '测试知识条目',
            'content' => '这是一条测试知识内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'tags' => 'GEO,优化,测试',
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 85,
        ]);

        $this->assertNotNull($knowledge->id);
        $this->assertEquals('测试知识条目', $knowledge->title);
        $this->assertEquals('这是一条测试知识内容', $knowledge->content);
        $this->assertEquals(GeoKnowledge::CATEGORY_GEO_RULE, $knowledge->category);
        $this->assertEquals(85, $knowledge->confidence);
        $this->assertTrue($knowledge->is_active);
    }

    public function test_update_knowledge_entry(): void
    {
        $knowledge = GeoKnowledge::create([
            'title' => '原始标题',
            'content' => '原始内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 70,
        ]);

        $updated = $this->service->update($knowledge, [
            'title' => '更新后的标题',
            'confidence' => 90,
        ]);

        $this->assertEquals('更新后的标题', $updated->title);
        $this->assertEquals(90, $updated->confidence);
        $this->assertEquals('原始内容', $updated->content); // Unchanged
    }

    public function test_delete_knowledge_entry(): void
    {
        $knowledge = GeoKnowledge::create([
            'title' => '待删除',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_BEST_PRACTICE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
        ]);

        $id = $knowledge->id;
        $this->service->delete($knowledge);

        $this->assertSoftDeleted('geo_knowledge_base', ['id' => $id]);
    }

    public function test_search_by_category(): void
    {
        GeoKnowledge::create([
            'title' => 'GEO规则1',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
        ]);
        GeoKnowledge::create([
            'title' => '最佳实践1',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_BEST_PRACTICE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
        ]);
        GeoKnowledge::create([
            'title' => 'GEO规则2',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_AI_GENERATED,
            'confidence' => 70,
        ]);

        $results = $this->service->search(category: GeoKnowledge::CATEGORY_GEO_RULE);
        $this->assertEquals(2, $results->total());

        $results = $this->service->search(category: GeoKnowledge::CATEGORY_BEST_PRACTICE);
        $this->assertEquals(1, $results->total());
    }

    public function test_search_by_query(): void
    {
        GeoKnowledge::create([
            'title' => '引用来源验证',
            'content' => '如何验证文章中的引用',
            'category' => GeoKnowledge::CATEGORY_QUALITY_STANDARD,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 90,
        ]);
        GeoKnowledge::create([
            'title' => '标题优化技巧',
            'content' => '提升标题SEO效果',
            'category' => GeoKnowledge::CATEGORY_OPTIMIZATION_TIP,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 85,
        ]);

        $results = $this->service->search(query: '引用');
        $this->assertEquals(1, $results->total());
        $this->assertEquals('引用来源验证', $results->first()->title);

        $results = $this->service->search(query: 'SEO');
        $this->assertEquals(1, $results->total());
    }

    public function test_get_stats(): void
    {
        GeoKnowledge::create([
            'title' => '条目1',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
            'usage_count' => 5,
        ]);
        GeoKnowledge::create([
            'title' => '条目2',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_BEST_PRACTICE,
            'source_type' => GeoKnowledge::SOURCE_AI_GENERATED,
            'confidence' => 90,
            'usage_count' => 3,
        ]);

        $stats = $this->service->getStats();

        $this->assertEquals(2, $stats['total']);
        $this->assertEquals(2, count($stats['categories']));
        $this->assertEquals(85, $stats['avg_confidence']);
        $this->assertEquals(8, $stats['total_usage']);
    }

    public function test_increment_usage(): void
    {
        $knowledge = GeoKnowledge::create([
            'title' => '测试',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
            'usage_count' => 0,
        ]);

        $this->service->applySuggestion($knowledge->id);

        $knowledge->refresh();
        $this->assertEquals(1, $knowledge->usage_count);
        $this->assertNotNull($knowledge->last_used_at);
    }

    public function test_model_category_labels(): void
    {
        $labels = GeoKnowledge::getCategoryLabels();
        $this->assertArrayHasKey(GeoKnowledge::CATEGORY_GEO_RULE, $labels);
        $this->assertArrayHasKey(GeoKnowledge::CATEGORY_BEST_PRACTICE, $labels);
        $this->assertArrayHasKey(GeoKnowledge::CATEGORY_CITATION_PATTERN, $labels);
        $this->assertCount(6, $labels);
    }

    public function test_model_source_type_labels(): void
    {
        $labels = GeoKnowledge::getSourceTypeLabels();
        $this->assertArrayHasKey(GeoKnowledge::SOURCE_MANUAL, $labels);
        $this->assertArrayHasKey(GeoKnowledge::SOURCE_AI_GENERATED, $labels);
        $this->assertCount(4, $labels);
    }

    public function test_model_accessors(): void
    {
        $knowledge = GeoKnowledge::create([
            'title' => '测试',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
            'tags' => '标签1, 标签2, 标签3',
            'related_keywords' => '关键词1, 关键词2',
        ]);

        $this->assertEquals('GEO 规则', $knowledge->category_label);
        $this->assertEquals('人工录入', $knowledge->source_type_label);
        $this->assertCount(3, $knowledge->tags_array);
        $this->assertCount(2, $knowledge->related_keywords_array);
    }

    public function test_inactive_entries_excluded_from_search(): void
    {
        GeoKnowledge::create([
            'title' => '活跃条目',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
            'is_active' => true,
        ]);
        GeoKnowledge::create([
            'title' => '停用条目',
            'content' => '内容',
            'category' => GeoKnowledge::CATEGORY_GEO_RULE,
            'source_type' => GeoKnowledge::SOURCE_MANUAL,
            'confidence' => 80,
            'is_active' => false,
        ]);

        $results = $this->service->search();
        $this->assertEquals(1, $results->total());
        $this->assertEquals('活跃条目', $results->first()->title);
    }
}
