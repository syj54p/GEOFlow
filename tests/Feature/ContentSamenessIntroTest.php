<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Services\GeoFlow\ContentSamenessChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CS-05 的「套话开头」判定读的是首段散文，不是字面首行。
 *
 * 批量生成的正文普遍以 Markdown 小标题开场，只比字面首行等于永远拿标题去撞套话句式，
 * 整条检测失明；同时直给事实的开头不许被误判，否则每次批量生产都要人工复核。
 */
final class ContentSamenessIntroTest extends TestCase
{
    use RefreshDatabase;

    public function test_throat_clearing_is_detected_after_markdown_headings(): void
    {
        $checker = $this->checker();

        $padded = $this->article('intro-after-heading', <<<'MD'
## 为什么需要数字化转型
在当今快速发展的数字化时代，许多企业面临着效率低下的痛点。

## 落地路径
先盘点流程，再迁移数据，最后按季度复盘。
MD);
        $report = $checker->evaluate($padded);
        $this->assertTrue($report['has_throat_clearing_intro'], '小标题之后的套话段必须算作文章开头');
        $this->assertStringContainsString('在当今快速发展的数字化时代', (string) $report['matched_intro_phrase']);
    }

    public function test_throat_clearing_is_detected_on_a_later_prose_line_of_the_first_paragraph(): void
    {
        $report = $this->checker()->evaluate($this->article('intro-second-prose-line', <<<'MD'
## 交付周期说明

先说结论：标准机型 15 个工作日出厂，定制机型 30 个工作日。

随着科技的不断发展，制造业的交付模型正在被重写。
MD));

        $this->assertTrue($report['has_throat_clearing_intro'], '首段里靠后的铺垫行也要命中');
        $this->assertStringContainsString('随着科技的不断发展', (string) $report['matched_intro_phrase']);
    }

    public function test_html_body_keeps_first_line_detection(): void
    {
        $report = $this->checker()->evaluate($this->article(
            'intro-html',
            '<p>随着科技的不断发展，零售业正在被重做一遍。</p>'
        ));

        $this->assertTrue($report['has_throat_clearing_intro'], 'HTML 正文的首行检测要保持');
    }

    public function test_leading_facts_are_not_flagged_as_throat_clearing(): void
    {
        $report = $this->checker()->evaluate($this->article('intro-clean-facts', <<<'MD'
## 长沙门店配送范围
长沙市内 3 家门店均支持当日达，下单后可在小程序查询骑手位置与预计送达时间。

## 门店地址
芙蓉区门店 0731-88880000，雨花区门店 0731-88881111。
MD));

        $this->assertFalse($report['has_throat_clearing_intro'], '直给事实的开头不该被误判');
        $this->assertNull($report['matched_intro_phrase']);
    }

    private function checker(): ContentSamenessChecker
    {
        if (Category::query()->where('slug', 'digital')->doesntExist()) {
            Category::query()->create(['name' => '数字化', 'slug' => 'digital']);
            Author::query()->create(['name' => '王五']);
        }

        return new ContentSamenessChecker();
    }

    private function article(string $slug, string $content): Article
    {
        return Article::query()->create([
            'title' => '样本文章 '.$slug,
            'slug' => $slug,
            'content' => $content,
            'category_id' => (int) Category::query()->where('slug', 'digital')->value('id'),
            'author_id' => (int) Author::query()->where('name', '王五')->value('id'),
            'status' => 'published',
            'review_status' => 'approved',
            'published_at' => now(),
        ]);
    }
}
