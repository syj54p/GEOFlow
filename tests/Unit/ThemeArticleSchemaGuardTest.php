<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * 主题文章模板只能「调用」结构化数据入口，不能自己拼一份字段清单。
 *
 * 26 个模板各写一遍 flat NewsArticle 的结局是：品牌主体、门店档案页、面包屑之间的互链
 * 只在没人用的兜底页上输出过。这条静态闸把口径钉死，新主题复制旧模板时也过不了。
 */
class ThemeArticleSchemaGuardTest extends TestCase
{
    /** @return array<string, list<string>> */
    public static function themeViews(): array
    {
        $cases = [];
        foreach (glob(dirname(__DIR__, 2).'/resources/views/theme/*/article.blade.php') ?: [] as $file) {
            $cases[basename(dirname($file))] = [$file];
        }

        return $cases;
    }

    public function test_the_guard_actually_scans_the_shipped_themes(): void
    {
        $this->assertGreaterThanOrEqual(26, count(self::themeViews()), '扫不到主题模板，这条闸形同虚设');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('themeViews')]
    public function test_every_theme_article_template_uses_the_shared_schema_entry(string $file): void
    {
        $source = (string) file_get_contents($file);
        $theme = basename(dirname($file));

        $this->assertStringNotContainsString(
            '$articleSchema = [',
            $source,
            $theme.' 又自己拼了一份 schema 数组，图谱会被静默替换成孤立节点'
        );
        $this->assertStringNotContainsString(
            '$schemaAt',
            $source,
            $theme.' 仍在模板里手搓 JSON-LD 的 @ 前缀键'
        );
        $this->assertSame(
            1,
            substr_count($source, 'ArticleSchemaPresenter::for('),
            $theme.' 必须且只能调用一次统一 schema 入口'
        );
        $this->assertStringContainsString('<x-json-ld :data="$articleSchema" />', $source, $theme.' 没有输出结构化数据');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('themeViews')]
    public function test_theme_schema_type_stays_in_the_allowed_set(string $file): void
    {
        $source = (string) file_get_contents($file);
        $this->assertSame(
            1,
            preg_match('/\'(Article|NewsArticle|BlogPosting)\',\n\s*\);\n\s*@endphp/', $source),
            basename(dirname($file)).' 传给统一入口的文章类型缺失或不在 schema.org 允许集合内'
        );
    }
}
