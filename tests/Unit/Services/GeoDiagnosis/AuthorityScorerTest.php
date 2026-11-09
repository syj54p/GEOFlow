<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoDiagnosis;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Services\GeoFlow\GeoDiagnosis\AuthorityScorer;
use App\Services\GeoFlow\GeoDiagnosis\Checkers\CitationCredibilityChecker;
use App\Services\GeoFlow\GeoDiagnosis\Checkers\ContentStructureQualityChecker;
use App\Services\GeoFlow\GeoDiagnosis\Checkers\DomainAuthorityChecker;
use Tests\TestCase;

/**
 * 权威性评分系统单元测试。
 *
 * 覆盖：
 *   - AuthorityScorer 三维评分计算
 *   - DomainAuthorityChecker 域名权威性评估
 *   - ContentStructureQualityChecker 内容结构质量评估
 *   - CitationCredibilityChecker 引用可信度评估
 */
class AuthorityScorerTest extends TestCase
{
    private AuthorityScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scorer = new AuthorityScorer();
    }

    private function createArticle(array $attributes = []): Article
    {
        $category = Category::query()->create(['name' => 'Cat', 'slug' => 'cat-' . uniqid()]);
        $author = Author::query()->create(['name' => 'Author', 'email' => 'a@' . uniqid() . '.com']);

        return Article::query()->create(array_merge([
            'title' => 'Test Article',
            'slug' => 'slug-' . uniqid(),
            'content' => '<p>Test content</p>',
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'draft',
            'review_status' => 'pending',
        ], $attributes));
    }

    // ==================== AuthorityScorer Tests ====================

    public function test_scorer_calculates_authority_score_with_all_dimensions(): void
    {
        $checkResults = [
            'domain_authority' => [
                ['passed' => true, 'score' => 80, 'dimension' => 'domain_authority'],
            ],
            'content_structure_quality' => [
                ['passed' => true, 'score' => 70, 'dimension' => 'content_structure_quality'],
            ],
            'citation_credibility' => [
                ['passed' => true, 'score' => 60, 'dimension' => 'citation_credibility'],
            ],
        ];

        $result = $this->scorer->score($checkResults);

        // 预期：80 * 0.35 + 70 * 0.35 + 60 * 0.30 = 28 + 24.5 + 18 = 70.5 ≈ 71
        $this->assertEquals(71, $result['authority_score']);
        $this->assertEquals(80, $result['domain_authority_score']);
        $this->assertEquals(70, $result['content_structure_quality_score']);
        $this->assertEquals(60, $result['citation_credibility_score']);
    }

    public function test_scorer_determines_high_authority_level(): void
    {
        $checkResults = [
            'domain_authority' => [['passed' => true, 'score' => 90, 'dimension' => 'domain_authority']],
            'content_structure_quality' => [['passed' => true, 'score' => 85, 'dimension' => 'content_structure_quality']],
            'citation_credibility' => [['passed' => true, 'score' => 80, 'dimension' => 'citation_credibility']],
        ];

        $result = $this->scorer->score($checkResults);

        // 90 * 0.35 + 85 * 0.35 + 80 * 0.30 = 31.5 + 29.75 + 24 = 85.25 ≈ 85
        $this->assertEquals(85, $result['authority_score']);
        $this->assertEquals('high', $result['authority_level']);
        $this->assertEquals('高权威性', $result['authority_level_label']);
        $this->assertEquals('极高', $result['citation_potential']);
    }

    public function test_scorer_determines_medium_authority_level(): void
    {
        $checkResults = [
            'domain_authority' => [['passed' => true, 'score' => 50, 'dimension' => 'domain_authority']],
            'content_structure_quality' => [['passed' => true, 'score' => 55, 'dimension' => 'content_structure_quality']],
            'citation_credibility' => [['passed' => true, 'score' => 45, 'dimension' => 'citation_credibility']],
        ];

        $result = $this->scorer->score($checkResults);

        // 50 * 0.35 + 55 * 0.35 + 45 * 0.30 = 17.5 + 19.25 + 13.5 = 50.25 ≈ 50
        $this->assertEquals(50, $result['authority_score']);
        $this->assertEquals('medium', $result['authority_level']);
        $this->assertEquals('中等权威性', $result['authority_level_label']);
    }

    public function test_scorer_determines_low_authority_level(): void
    {
        $checkResults = [
            'domain_authority' => [['passed' => false, 'score' => 20, 'dimension' => 'domain_authority']],
            'content_structure_quality' => [['passed' => false, 'score' => 25, 'dimension' => 'content_structure_quality']],
            'citation_credibility' => [['passed' => false, 'score' => 15, 'dimension' => 'citation_credibility']],
        ];

        $result = $this->scorer->score($checkResults);

        // 20 * 0.35 + 25 * 0.35 + 15 * 0.30 = 7 + 8.75 + 4.5 = 20.25 ≈ 20
        $this->assertEquals(20, $result['authority_score']);
        $this->assertEquals('low', $result['authority_level']);
        $this->assertEquals('低权威性', $result['authority_level_label']);
    }

    public function test_scorer_handles_missing_dimensions(): void
    {
        $checkResults = [
            'domain_authority' => [['passed' => true, 'score' => 80, 'dimension' => 'domain_authority']],
            // content_structure_quality missing
            // citation_credibility missing
        ];

        $result = $this->scorer->score($checkResults);

        // 80 * 0.35 + 0 * 0.35 + 0 * 0.30 = 28
        $this->assertEquals(28, $result['authority_score']);
        $this->assertEquals(80, $result['domain_authority_score']);
        $this->assertEquals(0, $result['content_structure_quality_score']);
        $this->assertEquals(0, $result['citation_credibility_score']);
    }

    public function test_scorer_averages_multiple_checkers_in_dimension(): void
    {
        $checkResults = [
            'domain_authority' => [
                ['passed' => true, 'score' => 80, 'dimension' => 'domain_authority'],
                ['passed' => true, 'score' => 60, 'dimension' => 'domain_authority'],
            ],
            'content_structure_quality' => [
                ['passed' => true, 'score' => 70, 'dimension' => 'content_structure_quality'],
            ],
            'citation_credibility' => [
                ['passed' => true, 'score' => 50, 'dimension' => 'citation_credibility'],
            ],
        ];

        $result = $this->scorer->score($checkResults);

        // domain_authority avg = (80 + 60) / 2 = 70
        // 70 * 0.35 + 70 * 0.35 + 50 * 0.30 = 24.5 + 24.5 + 15 = 64
        $this->assertEquals(64, $result['authority_score']);
        $this->assertEquals(70, $result['domain_authority_score']);
    }

    // ==================== DomainAuthorityChecker Tests ====================

    public function test_domain_authority_checker_high_authority_gov_domain(): void
    {
        $article = $this->createArticle(['content' => '<p>Test content</p>']);
        $checker = new DomainAuthorityChecker();

        $result = $checker->check($article, [
            'source_domain' => 'www.miit.gov.cn',
            'domain_age_years' => 10,
            'brand_recognition' => 'high',
        ]);

        $this->assertTrue($result['passed']);
        $this->assertGreaterThanOrEqual(70, $result['score']);
        $this->assertEquals('DA-01', $result['finding']['id']);
        $this->assertEquals('domain_authority', $result['finding']['dimension']);
    }

    public function test_domain_authority_checker_medium_authority_professional_platform(): void
    {
        $article = $this->createArticle(['content' => '<p>Test content</p>']);
        $checker = new DomainAuthorityChecker();

        $result = $checker->check($article, [
            'source_domain' => 'zhuanlan.zhihu.com',
            'domain_age_years' => 3,
            'brand_recognition' => 'medium',
        ]);

        $this->assertGreaterThanOrEqual(40, $result['score']);
        $this->assertLessThan(70, $result['score']);
    }

    public function test_domain_authority_checker_low_authority_unknown_domain(): void
    {
        $article = $this->createArticle(['content' => '<p>Test content</p>']);
        $checker = new DomainAuthorityChecker();

        $result = $checker->check($article, [
            'source_domain' => 'random-new-site.xyz',
            'domain_age_years' => 0.2,
            'brand_recognition' => 'low',
        ]);

        $this->assertFalse($result['passed']);
        $this->assertLessThan(40, $result['score']);
        $this->assertNotNull($result['recommendation']);
    }

    // ==================== ContentStructureQualityChecker Tests ====================

    public function test_content_structure_quality_checker_well_structured_content(): void
    {
        $content = <<<HTML
<h1>文章标题</h1>
<h2>第一章</h2>
<p>这是一个段落，包含一些数据：根据2025年调研，85%用户表示满意。性能提升30%。</p>
<h3>1.1 小节</h3>
<p>另一个段落，继续讨论相关内容。</p>
<table><tr><td>对比</td><td>数据</td></tr></table>
<p><strong>核心结论：</strong>这是总结性内容。</p>
HTML;

        $article = $this->createArticle(['content' => $content]);
        $checker = new ContentStructureQualityChecker();

        $result = $checker->check($article);

        $this->assertTrue($result['passed']);
        $this->assertGreaterThanOrEqual(60, $result['score']);
        $this->assertEquals('CSQ-01', $result['finding']['id']);
    }

    public function test_content_structure_quality_checker_poor_structure(): void
    {
        $content = '<p>这是一段很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长很长的文字没有任何结构。</p>';

        $article = $this->createArticle(['content' => $content]);
        $checker = new ContentStructureQualityChecker();

        $result = $checker->check($article);

        $this->assertFalse($result['passed']);
        $this->assertLessThan(60, $result['score']);
        $this->assertNotNull($result['recommendation']);
    }

    // ==================== CitationCredibilityChecker Tests ====================

    public function test_citation_credibility_checker_high_quality_citations(): void
    {
        $content = <<<HTML
<p>根据 IDC 2025 年报告，全球市场规模达到 5000 亿美元。</p>
<p><a href="https://www.gov.cn/policy">政府政策解读</a></p>
<p>来源：Gartner AI Market Report, 2025</p>
<p><strong>作者：</strong>张博士，资深分析师</p>
<p>更新日期：2025-10-01</p>
HTML;

        $article = $this->createArticle([
            'content' => $content,
            'published_at' => now()->subDays(30),
            'updated_at' => now()->subDays(7),
        ]);
        $checker = new CitationCredibilityChecker();

        $result = $checker->check($article);

        $this->assertTrue($result['passed']);
        $this->assertGreaterThanOrEqual(60, $result['score']);
        $this->assertEquals('CC-01', $result['finding']['id']);
    }

    public function test_citation_credibility_checker_low_quality(): void
    {
        $content = '<p>有人说这个产品很好用。</p>';

        $article = $this->createArticle([
            'content' => $content,
            'published_at' => now()->subYears(2),
        ]);
        $checker = new CitationCredibilityChecker();

        $result = $checker->check($article);

        $this->assertFalse($result['passed']);
        $this->assertLessThan(60, $result['score']);
        $this->assertNotNull($result['recommendation']);
    }

    // ==================== Static Method Tests ====================

    public function test_get_dimension_weights_returns_correct_structure(): void
    {
        $weights = AuthorityScorer::getDimensionWeights();

        $this->assertArrayHasKey('domain_authority', $weights);
        $this->assertArrayHasKey('content_structure_quality', $weights);
        $this->assertArrayHasKey('citation_credibility', $weights);

        // 权重总和应为 1.0
        $sum = array_sum($weights);
        $this->assertEqualsWithDelta(1.0, $sum, 0.001);
    }

    public function test_get_authority_levels_returns_correct_structure(): void
    {
        $levels = AuthorityScorer::getAuthorityLevels();

        $this->assertArrayHasKey('high', $levels);
        $this->assertArrayHasKey('medium', $levels);
        $this->assertArrayHasKey('low', $levels);

        $this->assertEquals(70, $levels['high']['min']);
        $this->assertEquals(40, $levels['medium']['min']);
        $this->assertEquals(0, $levels['low']['min']);
    }
}
