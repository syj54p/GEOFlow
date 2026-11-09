<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoFlow\CitationVerification;

use App\Models\Article;
use App\Models\CitationVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitationVerificationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_verification_record(): void
    {
        $article = $this->createTestArticle();

        $verification = CitationVerification::create([
            'article_id' => $article->id,
            'citation_url' => 'https://example.com/source',
            'citation_title' => '测试引用来源',
            'citation_context' => '文中引用此来源的上下文',
            'citation_type' => CitationVerification::TYPE_WEB,
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);

        $this->assertNotNull($verification->id);
        $this->assertEquals($article->id, $verification->article_id);
        $this->assertEquals(CitationVerification::STATUS_PENDING, $verification->verification_status);
    }

    public function test_status_labels(): void
    {
        $statuses = CitationVerification::getStatuses();
        $this->assertArrayHasKey(CitationVerification::STATUS_PENDING, $statuses);
        $this->assertArrayHasKey(CitationVerification::STATUS_PROCESSING, $statuses);
        $this->assertArrayHasKey(CitationVerification::STATUS_COMPLETED, $statuses);
        $this->assertArrayHasKey(CitationVerification::STATUS_FAILED, $statuses);
    }

    public function test_result_labels(): void
    {
        $results = CitationVerification::getResults();
        $this->assertArrayHasKey(CitationVerification::RESULT_ACCURATE, $results);
        $this->assertArrayHasKey(CitationVerification::RESULT_INACCURATE, $results);
        $this->assertArrayHasKey(CitationVerification::RESULT_PARTIALLY_ACCURATE, $results);
        $this->assertArrayHasKey(CitationVerification::RESULT_UNREACHABLE, $results);
    }

    public function test_type_labels(): void
    {
        $types = CitationVerification::getTypes();
        $this->assertArrayHasKey(CitationVerification::TYPE_WEB, $types);
        $this->assertArrayHasKey(CitationVerification::TYPE_ACADEMIC, $types);
        $this->assertArrayHasKey(CitationVerification::TYPE_OFFICIAL, $types);
    }

    public function test_status_accessor(): void
    {
        $verification = new CitationVerification([
            'verification_status' => CitationVerification::STATUS_COMPLETED,
            'verification_result' => CitationVerification::RESULT_ACCURATE,
        ]);

        $this->assertEquals('已验证', $verification->status_label);
        $this->assertEquals('准确', $verification->result_label);
    }

    public function test_status_color_accessor(): void
    {
        $verification = new CitationVerification([
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);
        $this->assertEquals('gray', $verification->status_color);

        $verification->verification_status = CitationVerification::STATUS_COMPLETED;
        $this->assertEquals('green', $verification->status_color);

        $verification->verification_status = CitationVerification::STATUS_FAILED;
        $this->assertEquals('red', $verification->status_color);
    }

    public function test_result_color_accessor(): void
    {
        $verification = new CitationVerification([
            'verification_result' => CitationVerification::RESULT_ACCURATE,
        ]);
        $this->assertEquals('green', $verification->result_color);

        $verification->verification_result = CitationVerification::RESULT_INACCURATE;
        $this->assertEquals('red', $verification->result_color);

        $verification->verification_result = CitationVerification::RESULT_PARTIALLY_ACCURATE;
        $this->assertEquals('yellow', $verification->result_color);
    }

    public function test_scope_of_status(): void
    {
        $article = $this->createTestArticle();

        CitationVerification::create([
            'article_id' => $article->id,
            'citation_url' => 'https://example.com/1',
            'citation_title' => '引用1',
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);
        CitationVerification::create([
            'article_id' => $article->id,
            'citation_url' => 'https://example.com/2',
            'citation_title' => '引用2',
            'verification_status' => CitationVerification::STATUS_COMPLETED,
            'verification_result' => CitationVerification::RESULT_ACCURATE,
            'verification_score' => 90,
        ]);

        $this->assertEquals(1, CitationVerification::ofStatus(CitationVerification::STATUS_PENDING)->count());
        $this->assertEquals(1, CitationVerification::ofStatus(CitationVerification::STATUS_COMPLETED)->count());
    }

    public function test_scope_of_article(): void
    {
        $article1 = $this->createTestArticle('文章1');
        $article2 = $this->createTestArticle('文章2');

        CitationVerification::create([
            'article_id' => $article1->id,
            'citation_url' => 'https://example.com/1',
            'citation_title' => '引用A',
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);
        CitationVerification::create([
            'article_id' => $article2->id,
            'citation_url' => 'https://example.com/2',
            'citation_title' => '引用B',
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);

        $this->assertEquals(1, CitationVerification::ofArticle($article1->id)->count());
        $this->assertEquals(1, CitationVerification::ofArticle($article2->id)->count());
    }

    public function test_scope_pending(): void
    {
        $article = $this->createTestArticle();

        CitationVerification::create([
            'article_id' => $article->id,
            'citation_url' => 'https://example.com/1',
            'citation_title' => '待验证',
            'verification_status' => CitationVerification::STATUS_PENDING,
        ]);
        CitationVerification::create([
            'article_id' => $article->id,
            'citation_url' => 'https://example.com/2',
            'citation_title' => '已完成',
            'verification_status' => CitationVerification::STATUS_COMPLETED,
            'verification_result' => CitationVerification::RESULT_ACCURATE,
        ]);

        $this->assertEquals(1, CitationVerification::pending()->count());
        $this->assertEquals(1, CitationVerification::completed()->count());
    }

    public function test_type_label_accessor(): void
    {
        $verification = new CitationVerification([
            'citation_type' => CitationVerification::TYPE_WEB,
        ]);
        $this->assertEquals('网页', $verification->type_label);

        $verification->citation_type = CitationVerification::TYPE_ACADEMIC;
        $this->assertEquals('学术', $verification->type_label);

        $verification->citation_type = CitationVerification::TYPE_OFFICIAL;
        $this->assertEquals('官方', $verification->type_label);
    }

    private function createTestArticle(string $title = '测试文章'): Article
    {
        // Ensure parent records exist for foreign keys
        $categoryId = \Illuminate\Support\Facades\DB::table('categories')->insertGetId([
            'name' => '测试分类',
            'slug' => 'test-category-' . uniqid(),
            'created_at' => now(),
        ]);
        $authorId = \Illuminate\Support\Facades\DB::table('authors')->insertGetId([
            'name' => '测试作者',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Use DB::table to avoid any model-specific issues
        $id = \Illuminate\Support\Facades\DB::table('articles')->insertGetId([
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title) . '-' . uniqid(),
            'content' => '测试内容 [引用来源](https://example.com)',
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
