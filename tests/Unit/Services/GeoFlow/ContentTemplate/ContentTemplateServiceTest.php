<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoFlow\ContentTemplate;

use App\Models\ContentTemplate;
use App\Services\GeoFlow\ContentTemplate\ContentTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentTemplateServiceTest extends TestCase
{
    use RefreshDatabase;

    private ContentTemplateService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ContentTemplateService::class);
    }

    public function test_recommend_template_returns_correct_type(): void
    {
        // Create templates of different types
        ContentTemplate::create([
            'name' => '产品评测模板',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'is_system' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        ContentTemplate::create([
            'name' => '选购指南模板',
            'type' => ContentTemplate::TYPE_BUYING_GUIDE,
            'is_active' => true,
            'is_system' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        // Test recommendation by content type
        $result = $this->service->recommendTemplate('review');
        $this->assertNotNull($result);
        $this->assertEquals(ContentTemplate::TYPE_PRODUCT_REVIEW, $result->type);

        $result = $this->service->recommendTemplate('guide');
        $this->assertNotNull($result);
        $this->assertEquals(ContentTemplate::TYPE_BUYING_GUIDE, $result->type);

        $result = $this->service->recommendTemplate('comparison');
        $this->assertNull($result); // No comparison template created
    }

    public function test_recommend_template_returns_popular_when_no_match(): void
    {
        ContentTemplate::create([
            'name' => 'FAQ模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => true,
            'is_system' => true,
            'usage_count' => 10,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        $result = $this->service->recommendTemplate('unknown_type');
        $this->assertNotNull($result);
        $this->assertEquals(ContentTemplate::TYPE_FAQ, $result->type);
    }

    public function test_validate_content_quality_passes_good_content(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'prompt_variables' => [],
            'quality_criteria' => [
                'min_word_count' => 100,
                'heading_structure' => ['min_h2' => 2],
                'required_elements' => ['tables', 'lists'],
            ],
        ]);

        $content = '
            <h1>产品评测标题</h1>
            <h2>第一部分</h2>
            <p>这是一段足够长的内容，用于测试字数统计功能。我们需要确保内容超过100字，这样才能通过字数检查。这段文字包含了足够的中文字符来满足最低字数要求。</p>
            <h2>第二部分</h2>
            <p>更多内容在这里。我们需要确保有足够的段落来满足字数要求。这是额外的文本，用于填充内容。</p>
            <h3>子章节</h3>
            <table><tr><td>数据</td></tr></table>
            <ul><li>列表项1</li><li>列表项2</li></ul>
        ';

        $result = $this->service->validateContentQuality($template, $content);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('score', $result);
        $this->assertArrayHasKey('passed', $result);
        $this->assertArrayHasKey('details', $result);
        $this->assertGreaterThanOrEqual(70, $result['score']);
    }

    public function test_validate_content_quality_fails_short_content(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'prompt_variables' => [],
            'quality_criteria' => [
                'min_word_count' => 500,
            ],
        ]);

        $content = '<p>短内容</p>';

        $result = $this->service->validateContentQuality($template, $content);

        $this->assertLessThan(70, $result['score']);
        $this->assertFalse($result['passed']);
        $this->assertArrayHasKey('word_count', $result['details']);
        $this->assertFalse($result['details']['word_count']['passed']);
    }

    public function test_validate_structure_completeness(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_TUTORIAL,
            'is_active' => true,
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
            'structure' => [
                'introduction' => [
                    'label' => '引言',
                    'type' => 'text',
                    'elements' => [
                        'paragraphs' => ['type' => 'text', 'min_count' => 2],
                    ],
                ],
                'steps' => [
                    'label' => '步骤',
                    'type' => 'list',
                    'elements' => [
                        'items' => ['type' => 'step', 'min_count' => 3],
                    ],
                ],
            ],
        ]);

        $proposedStructure = [
            'introduction' => [
                'paragraphs' => ['count' => 3],
            ],
            'steps' => [
                'items' => ['count' => 5],
            ],
        ];

        $result = $this->service->validateStructureCompleteness($template, $proposedStructure);

        $this->assertTrue($result['is_complete']);
        $this->assertEmpty($result['missing_sections']);
        $this->assertEmpty($result['incomplete_elements']);
        $this->assertEquals(1.0, $result['completeness_score']);
    }

    public function test_validate_structure_completeness_missing_sections(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_TUTORIAL,
            'is_active' => true,
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
            'structure' => [
                'introduction' => ['label' => '引言', 'type' => 'text'],
                'steps' => ['label' => '步骤', 'type' => 'list'],
                'conclusion' => ['label' => '总结', 'type' => 'text'],
            ],
        ]);

        $proposedStructure = [
            'introduction' => [],
            // Missing 'steps' and 'conclusion'
        ];

        $result = $this->service->validateStructureCompleteness($template, $proposedStructure);

        $this->assertFalse($result['is_complete']);
        $this->assertContains('steps', $result['missing_sections']);
        $this->assertContains('conclusion', $result['missing_sections']);
    }

    public function test_render_prompt_with_variables(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_template' => '请为{{product_name}}写一篇{{content_type}}类型的评测文章。关键词：{{keywords}}',
            'prompt_variables' => [
                'product_name' => ['type' => 'string', 'required' => true],
                'content_type' => ['type' => 'string', 'default' => 'product_review'],
                'keywords' => ['type' => 'array', 'default' => []],
            ],
        ]);

        $variables = [
            'product_name' => 'iPhone 15 Pro',
            'keywords' => ['苹果', '手机', '评测'],
        ];

        $result = $this->service->renderPrompt($template, $variables);

        $this->assertStringContainsString('iPhone 15 Pro', $result);
        $this->assertStringContainsString('product_review', $result);
        $this->assertStringContainsString('苹果, 手机, 评测', $result);
    }

    public function test_render_prompt_with_empty_template(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
            'prompt_template' => '',
        ]);

        $result = $this->service->renderPrompt($template, []);

        $this->assertEquals('', $result);
    }

    public function test_get_active_templates(): void
    {
        ContentTemplate::create([
            'name' => '活跃模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => true,
            'sort_order' => 1,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        ContentTemplate::create([
            'name' => '禁用模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => false,
            'sort_order' => 2,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        $result = $this->service->getActiveTemplates();

        $this->assertCount(1, $result);
        $this->assertEquals('活跃模板', $result->first()->name);
    }

    public function test_get_templates_grouped_by_type(): void
    {
        ContentTemplate::create([
            'name' => '评测模板',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        ContentTemplate::create([
            'name' => '指南模板',
            'type' => ContentTemplate::TYPE_BUYING_GUIDE,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        ContentTemplate::create([
            'name' => '评测模板2',
            'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
            'is_active' => true,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        $result = $this->service->getTemplatesGroupedByType();

        $this->assertCount(2, $result); // 2 types
        $this->assertCount(2, $result[ContentTemplate::TYPE_PRODUCT_REVIEW]);
        $this->assertCount(1, $result[ContentTemplate::TYPE_BUYING_GUIDE]);
    }

    public function test_generate_structure_suggestion(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_TUTORIAL,
            'is_active' => true,
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
            'structure' => [
                'introduction' => [
                    'label' => '引言',
                    'type' => 'text',
                    'description' => '简要介绍主题',
                    'elements' => [
                        'paragraphs' => [
                            'type' => 'text',
                            'min_count' => 2,
                            'description' => '至少2段引言',
                        ],
                    ],
                ],
            ],
        ]);

        $context = ['keywords' => ['教程', '入门']];
        $result = $this->service->generateStructureSuggestion($template, $context);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals('introduction', $result[0]['key']);
        $this->assertEquals('引言', $result[0]['label']);
        $this->assertArrayHasKey('requirements', $result[0]);
        $this->assertArrayHasKey('suggested_keywords', $result[0]);
    }

    public function test_record_template_usage(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => true,
            'usage_count' => 0,
            'success_rate' => 0,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        $this->service->recordTemplateUsage($template, true);

        $template->refresh();
        $this->assertEquals(1, $template->usage_count);
        $this->assertEquals(100, $template->success_rate);
        $this->assertNotNull($template->last_used_at);
    }

    public function test_record_template_usage_with_failure(): void
    {
        $template = ContentTemplate::create([
            'name' => '测试模板',
            'type' => ContentTemplate::TYPE_FAQ,
            'is_active' => true,
            'usage_count' => 10,
            'success_rate' => 80,
            'structure' => [],
            'geo_optimization_rules' => [],
            'quality_criteria' => [],
            'prompt_variables' => [],
        ]);

        $this->service->recordTemplateUsage($template, false);

        $template->refresh();
        $this->assertEquals(11, $template->usage_count);
        $this->assertLessThan(80, $template->success_rate);
    }
}
