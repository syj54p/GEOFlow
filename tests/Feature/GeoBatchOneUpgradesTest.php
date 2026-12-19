<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Services\GeoFlow\ContentSamenessChecker;
use App\Services\GeoFlow\GeoDiagnosis\Checkers\SchemaOrgChecker;
use App\Services\Site\SiteUrlGenerator;
use App\Support\Site\RobotsPolicy;
use App\Support\Site\SchemaGraphBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GeoBatchOneUpgradesTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_txt_separates_search_bots_and_training_bots_with_content_signal(): void
    {
        $response = $this->get('/robots.txt');
        $response->assertOk();

        $body = (string) $response->getContent();
        $this->assertStringContainsString('Content-Signal: search=yes, ai-train=yes', $body);
        $this->assertStringContainsString("User-agent: OAI-SearchBot\nAllow: /", $body);
        $this->assertStringContainsString("User-agent: PerplexityBot\nAllow: /", $body);
        $this->assertStringContainsString("User-agent: GPTBot\nAllow: /", $body);

        $searchOnly = RobotsPolicy::render(
            true,
            'https://example.test/sitemap.xml',
            'https://example.test/sitemap.txt',
            ['allow_search_bots' => true, 'allow_training_bots' => false],
        );
        $this->assertStringContainsString('Content-Signal: search=yes, ai-train=no', $searchOnly);
        $this->assertStringContainsString("User-agent: OAI-SearchBot\nAllow: /", $searchOnly);
        $this->assertStringContainsString("User-agent: GPTBot\nDisallow: /", $searchOnly);
        $this->assertStringContainsString("User-agent: ClaudeBot\nDisallow: /", $searchOnly);
    }

    public function test_llms_txt_stays_within_15kb_budget_and_links_to_llms_full_txt(): void
    {
        $category = Category::query()->create(['name' => 'GEO 工程', 'slug' => 'geo-eng']);
        $author = Author::query()->create(['name' => 'Test Author', 'email' => 'author@example.test']);

        for ($i = 1; $i <= 80; $i++) {
            Article::query()->create([
                'title' => "GEO 实战指南第 {$i} 篇：结构化数据与引文工程深度解析",
                'slug' => "geo-guide-{$i}",
                'excerpt' => str_repeat('这是用于测试 llms.txt 体积预算与信噪比控制的摘要内容。', 6),
                'content' => '正文内容',
                'category_id' => $category->id,
                'author_id' => $author->id,
                'status' => 'published',
                'review_status' => 'approved',
                'published_at' => now()->subMinutes($i),
            ]);
        }

        $llmsRes = $this->get('/llms.txt');
        $llmsRes->assertOk();
        $llmsBody = (string) $llmsRes->getContent();

        $this->assertLessThanOrEqual(15360, strlen($llmsBody));
        $this->assertStringContainsString('## About / Canonical Entity', $llmsBody);
        $this->assertStringContainsString('## Optional', $llmsBody);
        $this->assertStringContainsString('/llms-full.txt', $llmsBody);

        $fullRes = $this->get('/llms-full.txt');
        $fullRes->assertOk();
        $fullBody = (string) $fullRes->getContent();
        $this->assertGreaterThan(strlen($llmsBody), strlen($fullBody));
        $this->assertStringContainsString('geo-guide-80', $fullBody);
    }

    public function test_schema_graph_builder_and_checker_produce_connected_graph_and_sanitize_same_as(): void
    {
        $category = Category::query()->create(['name' => '技术架构', 'slug' => 'arch']);
        $author = Author::query()->create([
            'name' => '张三',
            'email' => 'zhangsan@example.test',
            'website' => 'https://github.com/zhangsan',
        ]);
        $article = Article::query()->create([
            'title' => 'Schema.org @graph 实战',
            'slug' => 'schema-graph-practice',
            'excerpt' => '构建零孤立节点的 Schema.org 图谱',
            'content' => '正文内容',
            'keywords' => 'Schema.org,GEO,JSON-LD',
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'published',
            'review_status' => 'approved',
            'published_at' => now(),
        ]);

        $graph = SchemaGraphBuilder::forArticle(
            $article,
            app(SiteUrlGenerator::class),
            [
                'site_name' => 'GEOFlow 测试站',
                'organization_same_as' => "https://github.com/yaojingang\nhttps://github.com/yaojingang/GEOFlow\nhttps://doi.org/10.1000/182",
            ],
            '构建零孤立节点的 Schema.org 图谱',
            ['Schema.org', 'GEO'],
        );

        $this->assertSame('https://schema.org', $graph['@context']);
        $this->assertIsArray($graph['@graph']);

        $orgNode = collect($graph['@graph'])->firstWhere('@type', 'Organization');
        $this->assertSame(['https://github.com/yaojingang'], $orgNode['sameAs']);

        $article->schema_org_data = $graph;
        $checker = new SchemaOrgChecker();
        $result = $checker->check($article);

        $this->assertTrue($result['passed']);
        $this->assertSame(100, $result['score']);

        $pageRes = $this->get('/article/schema-graph-practice');
        $pageRes->assertOk();
        $pageRes->assertSee('"@graph"', false);
        $pageRes->assertSee('#organization', false);
    }

    public function test_content_sameness_checker_detects_swapped_noun_templates_and_throat_clearing_intros(): void
    {
        $category = Category::query()->create(['name' => '行业方案', 'slug' => 'solutions']);
        $author = Author::query()->create(['name' => '李四', 'email' => 'lisi@example.test']);

        $templateBody = <<<'MD'
## 为什么企业需要数字化转型
在当今快速发展的数字化时代，许多企业面临着效率低下的痛点。通过引入智能管理系统，可以将整体运营效率提升 35%，并将人工成本降低 20%。

## 核心实施步骤
第一步进行现状盘点，第二步完成数据迁移，第三步组织全员培训与上线验收。

## 常见问题解答
问：实施周期需要多久？答：通常在 14 到 30 个工作日内即可完成全部部署。
MD;

        $a1 = Article::query()->create([
            'title' => '长沙餐饮行业数字化转型方案',
            'slug' => 'changsha-catering-digital',
            'content' => str_replace('企业', '长沙餐饮企业', $templateBody),
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'published',
            'review_status' => 'approved',
        ]);

        $a2 = Article::query()->create([
            'title' => '武汉物流行业数字化转型方案',
            'slug' => 'wuhan-logistics-digital',
            'content' => str_replace('企业', '武汉物流企业', $templateBody),
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'published',
            'review_status' => 'approved',
        ]);

        $checker = new \App\Services\GeoFlow\GeoDiagnosis\Checkers\ContentSamenessDiagnosisChecker();
        $res = $checker->check($a2);

        $this->assertFalse($res['passed']);
        $this->assertSame('CS-05', $res['finding']['id']);
        $this->assertTrue($res['finding']['details']['has_throat_clearing_intro']);
        $this->assertGreaterThanOrEqual(0.72, $res['finding']['details']['max_similarity']);
    }

    /**
     * 套话检测读的是首段散文，不是字面首行：批量正文都以 ## 小标题开场，
     * 只比首行会让检测整条失明；同时干净开头不能被误伤，否则每次批量生产都要人工复核。
     */
    public function test_throat_clearing_detection_reads_the_first_prose_paragraph(): void
    {
        $category = Category::query()->create(['name' => '数字化', 'slug' => 'digital']);
        $author = Author::query()->create(['name' => '王五']);
        $checker = new ContentSamenessChecker();

        $markdown = $this->sampleArticle($category, $author, 'markdown-padded', <<<'MD'
## 为什么需要数字化转型
在当今快速发展的数字化时代，许多企业面临着效率低下的痛点。

## 落地路径
先盘点流程，再迁移数据，最后按季度复盘。
MD);
        $report = $checker->evaluate($markdown);
        $this->assertTrue($report['has_throat_clearing_intro'], 'Markdown 小标题之后的套话段必须算作开头');
        $this->assertStringContainsString('在当今快速发展的数字化时代', (string) $report['matched_intro_phrase']);

        $html = $this->sampleArticle($category, $author, 'html-padded', '<p>随着科技的不断发展，零售业正在被重做一遍。</p>');
        $this->assertTrue($checker->evaluate($html)['has_throat_clearing_intro'], 'HTML 正文的首行检测要继续保持');

        $clean = $this->sampleArticle($category, $author, 'clean-facts', <<<'MD'
## 长沙门店配送范围
长沙市内 3 家门店均支持当日达，下单后可在小程序查询骑手位置与预计送达时间。
MD);
        $this->assertFalse($checker->evaluate($clean)['has_throat_clearing_intro'], '直给事实的开头不该被误判');
    }

    private function sampleArticle(Category $category, Author $author, string $slug, string $content): Article
    {
        return Article::query()->create([
            'title' => '样本文章 '.$slug,
            'slug' => $slug,
            'content' => $content,
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'published',
            'review_status' => 'approved',
            'published_at' => now(),
        ]);
    }
}
