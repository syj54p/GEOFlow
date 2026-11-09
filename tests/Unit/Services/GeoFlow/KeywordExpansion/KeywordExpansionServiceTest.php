<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoFlow\KeywordExpansion;

use App\Models\Keyword;
use App\Models\KeywordLibrary;
use App\Services\GeoFlow\KeywordExpansion\KeywordExpansionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeywordExpansionServiceTest extends TestCase
{
    use RefreshDatabase;

    private KeywordExpansionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new KeywordExpansionService();
    }

    /** @test */
    public function it_generates_core_high_freq_keywords(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => '智能咖啡机',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 3);

        $this->assertNotEmpty($expandedKeywords);
        
        $coreKeywords = $expandedKeywords->filter(
            fn (array $kw) => $kw['keyword_type'] === Keyword::TYPE_CORE_HIGH_FREQ
        );
        
        $this->assertGreaterThan(0, $coreKeywords->count());
        
        foreach ($coreKeywords as $keyword) {
            $this->assertEquals(Keyword::TYPE_CORE_HIGH_FREQ, $keyword['keyword_type']);
            $this->assertEquals(Keyword::INTENT_TRANSACTIONAL, $keyword['intent_type']);
            $this->assertGreaterThanOrEqual(0, $keyword['search_volume']);
            $this->assertLessThanOrEqual(100, $keyword['search_volume']);
            $this->assertGreaterThanOrEqual(0, $keyword['priority_score']);
            $this->assertLessThanOrEqual(100, $keyword['priority_score']);
        }
    }

    /** @test */
    public function it_generates_long_tail_question_keywords(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => '项目管理工具',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 3);

        $longTailKeywords = $expandedKeywords->filter(
            fn (array $kw) => $kw['keyword_type'] === Keyword::TYPE_LONG_TAIL_QUESTION
        );

        $this->assertGreaterThan(0, $longTailKeywords->count());

        foreach ($longTailKeywords as $keyword) {
            $this->assertEquals(Keyword::TYPE_LONG_TAIL_QUESTION, $keyword['keyword_type']);
            $this->assertEquals(Keyword::INTENT_INFORMATIONAL, $keyword['intent_type']);
            $this->assertMatchesRegularExpression('/如何|怎么|为什么|什么|哪些|区别/', $keyword['keyword']);
        }
    }

    /** @test */
    public function it_generates_competitor_compare_keywords(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => 'Notion',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 3);

        $competitorKeywords = $expandedKeywords->filter(
            fn (array $kw) => $kw['keyword_type'] === Keyword::TYPE_COMPETITOR_COMPARE
        );

        $this->assertGreaterThan(0, $competitorKeywords->count());

        foreach ($competitorKeywords as $keyword) {
            $this->assertEquals(Keyword::TYPE_COMPETITOR_COMPARE, $keyword['keyword_type']);
            $this->assertEquals(Keyword::INTENT_INVESTIGATIONAL, $keyword['intent_type']);
            $this->assertMatchesRegularExpression('/对比|评测|哪个好|vs|替代|优缺点|性价比/', $keyword['keyword']);
        }
    }

    /** @test */
    public function it_calculates_priority_score_with_correct_weights(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => '测试关键词',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 1);

        foreach ($expandedKeywords as $keyword) {
            $expectedScore = (int) round(
                $keyword['search_volume'] * 0.30 +
                $keyword['intent_match'] * 0.30 +
                $keyword['ai_citation_potential'] * 0.20 +
                $keyword['content_feasibility'] * 0.20
            );

            $this->assertEquals($expectedScore, $keyword['priority_score']);
        }
    }

    /** @test */
    public function it_sorts_keywords_by_priority_score_descending(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => '测试',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 5);

        $scores = $expandedKeywords->pluck('priority_score')->all();
        $sortedScores = $scores;
        rsort($sortedScores);

        $this->assertEquals($sortedScores, $scores);
    }

    /** @test */
    public function it_uses_seed_keywords_when_provided(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        $seedKeywords = ['智能手表', '运动手环'];
        $expandedKeywords = $this->service->expand($library->id, $seedKeywords, 2);

        $this->assertNotEmpty($expandedKeywords);

        foreach ($expandedKeywords as $keyword) {
            $this->assertContains($keyword['source_keyword'], $seedKeywords);
        }
    }

    /** @test */
    public function it_saves_expanded_keywords_to_database(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 1, // 初始已有 1 个关键词
        ]);

        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => '测试关键词',
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 2);
        $importedCount = $this->service->saveExpandedKeywords($library->id, $expandedKeywords);

        $this->assertGreaterThan(0, $importedCount);

        $library->refresh();
        // 注意：核心高频词和竞品对比词可能有重复（如"xxx哪个好"），所以实际导入数量可能少于理论最大值
        $this->assertEquals($importedCount + 1, $library->keyword_count);

        $savedKeywords = Keyword::query()
            ->where('library_id', $library->id)
            ->whereNotNull('ai_expanded_at')
            ->count();

        $this->assertEquals($importedCount, $savedKeywords);
    }

    /** @test */
    public function it_skips_duplicate_keywords_when_saving(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 1, // 已有关键词数量
        ]);

        $existingKeyword = '测试关键词推荐';
        Keyword::query()->create([
            'library_id' => $library->id,
            'keyword' => $existingKeyword,
            'used_count' => 0,
            'usage_count' => 0,
        ]);

        $expandedKeywords = collect([
            [
                'keyword' => $existingKeyword,
                'keyword_type' => Keyword::TYPE_CORE_HIGH_FREQ,
                'intent_type' => Keyword::INTENT_TRANSACTIONAL,
                'search_volume' => 80,
                'intent_match' => 75,
                'ai_citation_potential' => 70,
                'content_feasibility' => 65,
                'priority_score' => 73,
                'source_keyword' => '测试关键词',
            ],
            [
                'keyword' => '新的关键词',
                'keyword_type' => Keyword::TYPE_LONG_TAIL_QUESTION,
                'intent_type' => Keyword::INTENT_INFORMATIONAL,
                'search_volume' => 60,
                'intent_match' => 80,
                'ai_citation_potential' => 75,
                'content_feasibility' => 70,
                'priority_score' => 71,
                'source_keyword' => '测试关键词',
            ],
        ]);

        $importedCount = $this->service->saveExpandedKeywords($library->id, $expandedKeywords);

        $this->assertEquals(1, $importedCount);

        $library->refresh();
        // 原有 1 个 + 新导入 1 个 = 2
        $this->assertEquals(2, $library->keyword_count);
    }

    /** @test */
    public function it_returns_empty_collection_when_no_seed_keywords_and_library_empty(): void
    {
        $library = KeywordLibrary::query()->create([
            'name' => 'Test Library',
            'description' => 'Test Description',
            'keyword_count' => 0,
        ]);

        $expandedKeywords = $this->service->expand($library->id, [], 5);

        $this->assertTrue($expandedKeywords->isEmpty());
    }

    /** @test */
    public function it_throws_exception_for_nonexistent_library(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Keyword library 999 not found');

        $this->service->expand(999, ['测试'], 5);
    }
}
