<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Models\Article;
use App\Services\Site\SiteUrlGenerator;

/**
 * 文章页结构化数据的唯一生成入口：主题模板只调用一次，不再各自拼一份字段清单。
 *
 * 26 个主题模板各写一遍 flat NewsArticle 是「图谱只在兜底页生效」的根因——线下实体、品牌主体、
 * 面包屑之间的互链在真实站点上从未输出过。收在这里之后，模板的差异只剩节点类型这一个参数。
 */
final class ArticleSchemaPresenter
{
    /**
     * @param  list<string>  $tags
     * @return array<string, mixed>
     */
    public static function for(
        Article $article,
        string $siteName,
        string $siteDescription = '',
        string $pageDescription = '',
        array $tags = [],
        string $type = 'Article',
    ): array {
        $settings = SiteSettingsBag::all();
        $settings['site_name'] = $siteName;
        if ($siteDescription !== '') {
            $settings['site_description'] = $siteDescription;
        }

        $urls = app(SiteUrlGenerator::class);
        $raw = is_array($article->schema_org_data ?? null) ? $article->schema_org_data : [];

        return $raw !== []
            ? SchemaGraphBuilder::normalizeToGraph($raw, $article, $urls, $settings)
            : SchemaGraphBuilder::forArticle($article, $urls, $settings, $pageDescription, $tags, $type);
    }
}
