<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoFlow\GeoVerificationReport;

use App\Models\Article;
use App\Models\GeoVerificationReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeoVerificationReportModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_report(): void
    {
        $article = $this->createTestArticle();

        $report = GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'total_citations' => 5,
            'accurate_citations' => 3,
            'inaccurate_citations' => 1,
            'partially_accurate_citations' => 1,
            'unreachable_citations' => 0,
            'failed_citations' => 0,
            'average_citation_score' => 82,
            'content_quality_score' => 75,
            'geo_optimization_score' => 70,
            'overall_score' => 72,
            'summary' => '这是一份测试报告摘要',
        ]);

        $this->assertNotNull($report->id);
        $this->assertEquals($article->id, $report->article_id);
        $this->assertEquals(GeoVerificationReport::STATUS_COMPLETED, $report->status);
    }

    public function test_status_accessor(): void
    {
        $report = new GeoVerificationReport([
            'status' => GeoVerificationReport::STATUS_COMPLETED,
        ]);
        $this->assertEquals('已完成', $report->status_label);
        $this->assertEquals('green', $report->status_color);

        $report->status = GeoVerificationReport::STATUS_PENDING;
        $this->assertEquals('待生成', $report->status_label);
        $this->assertEquals('gray', $report->status_color);

        $report->status = GeoVerificationReport::STATUS_GENERATING;
        $this->assertEquals('生成中', $report->status_label);
        $this->assertEquals('blue', $report->status_color);

        $report->status = GeoVerificationReport::STATUS_FAILED;
        $this->assertEquals('生成失败', $report->status_label);
        $this->assertEquals('red', $report->status_color);
    }

    public function test_score_grade_accessor(): void
    {
        $report = new GeoVerificationReport(['overall_score' => 90]);
        $this->assertEquals('优秀', $report->score_grade);

        $report->overall_score = 75;
        $this->assertEquals('良好', $report->score_grade);

        $report->overall_score = 60;
        $this->assertEquals('及格', $report->score_grade);

        $report->overall_score = 30;
        $this->assertEquals('需改进', $report->score_grade);
    }

    public function test_score_color_accessor(): void
    {
        $report = new GeoVerificationReport(['overall_score' => 90]);
        $this->assertEquals('green', $report->score_color);

        $report->overall_score = 75;
        $this->assertEquals('blue', $report->score_color);

        $report->overall_score = 60;
        $this->assertEquals('yellow', $report->score_color);

        $report->overall_score = 30;
        $this->assertEquals('red', $report->score_color);
    }

    public function test_scope_of_status(): void
    {
        $article = $this->createTestArticle();

        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'overall_score' => 80,
        ]);
        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_FAILED,
            'overall_score' => 0,
        ]);

        $this->assertEquals(1, GeoVerificationReport::ofStatus(GeoVerificationReport::STATUS_COMPLETED)->count());
        $this->assertEquals(1, GeoVerificationReport::ofStatus(GeoVerificationReport::STATUS_FAILED)->count());
    }

    public function test_scope_completed(): void
    {
        $article = $this->createTestArticle();

        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'overall_score' => 80,
        ]);
        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_PENDING,
        ]);

        $this->assertEquals(1, GeoVerificationReport::completed()->count());
    }

    public function test_scope_by_score(): void
    {
        $article = $this->createTestArticle();

        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'overall_score' => 90,
        ]);
        GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'overall_score' => 50,
        ]);

        $this->assertEquals(1, GeoVerificationReport::byScore(80)->count());
        $this->assertEquals(2, GeoVerificationReport::byScore(40)->count());
    }

    public function test_calculate_overall_score(): void
    {
        $report = new GeoVerificationReport([
            'content_quality_score' => 80,
            'geo_optimization_score' => 70,
            'average_citation_score' => 90,
        ]);

        $score = $report->calculateOverallScore();

        // Simple average: (80 + 70 + 90) / 3 = 80
        $expected = (int) round((80 + 70 + 90) / 3);
        $this->assertEquals($expected, $score);
    }

    public function test_calculate_overall_score_with_nulls(): void
    {
        $report = new GeoVerificationReport([
            'content_quality_score' => 80,
            'geo_optimization_score' => null,
            'average_citation_score' => 90,
        ]);

        $score = $report->calculateOverallScore();

        // Only content_quality and citation should count
        $this->assertGreaterThan(0, $score);
        $this->assertLessThanOrEqual(100, $score);
    }

    public function test_casts_json_fields(): void
    {
        $article = $this->createTestArticle();

        $report = GeoVerificationReport::create([
            'article_id' => $article->id,
            'status' => GeoVerificationReport::STATUS_COMPLETED,
            'overall_score' => 80,
            'citation_analysis' => ['key' => 'value'],
            'quality_analysis' => ['score' => 85],
            'recommendations' => [['text' => '建议1'], ['text' => '建议2']],
        ]);

        $report->refresh();

        $this->assertIsArray($report->citation_analysis);
        $this->assertEquals('value', $report->citation_analysis['key']);
        $this->assertIsArray($report->quality_analysis);
        $this->assertIsArray($report->recommendations);
        $this->assertCount(2, $report->recommendations);
    }

    private function createTestArticle(string $title = '测试文章'): Article
    {
        // Ensure parent records exist for foreign keys
        $categoryId = DB::table('categories')->insertGetId([
            'name' => '测试分类',
            'slug' => 'test-category-' . uniqid(),
            'created_at' => now(),
        ]);
        $authorId = DB::table('authors')->insertGetId([
            'name' => '测试作者',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $id = DB::table('articles')->insertGetId([
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title) . '-' . uniqid(),
            'content' => '测试内容',
            'category_id' => $categoryId,
            'author_id' => $authorId,
            'status' => 'published',
            'review_status' => 'approved',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Article::find($id);
    }
}
