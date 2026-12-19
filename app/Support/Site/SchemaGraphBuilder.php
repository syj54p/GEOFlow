<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Models\Article;
use App\Models\LocalEntity;
use App\Services\LocalEntity\EntitySurfaceDigest;
use App\Services\Site\SiteUrlGenerator;
use Illuminate\Support\Facades\Schema;

/**
 * 构建互联互通的 Schema.org @graph JSON-LD 结构化数据，使用稳定 @id 锚点消除孤立实体节点。
 */
final class SchemaGraphBuilder
{
    private const CONTEXT = 'https://schema.org';

    /** 文章节点允许的类型：主题模板按自身定位选择，其余取值一律回落 Article。 */
    private const ARTICLE_TYPES = ['Article', 'NewsArticle', 'BlogPosting'];

    /**
     * 为前台文章详情页构建完整的 @graph JSON-LD（WebSite + Organization + Person + WebPage + Article + BreadcrumbList）。
     *
     * @param  array<string, string>  $siteSettings
     * @param  list<string>  $tags
     * @return array<string, mixed>
     */
    public static function forArticle(
        Article $article,
        SiteUrlGenerator $urls,
        array $siteSettings = [],
        string $description = '',
        array $tags = [],
        string $type = 'Article',
    ): array {
        $homeUrl = rtrim($urls->home(), '/').'/';
        $aboutUrl = $urls->about();
        $articleUrl = $urls->article($article);
        $siteName = trim((string) ($siteSettings['site_name'] ?? config('geoflow.site_name', config('app.name', 'GEOFlow'))));
        if ($siteName === '') {
            $siteName = 'GEOFlow';
        }
        $siteDescription = trim((string) ($siteSettings['site_description'] ?? config('geoflow.site_description', '')));
        $siteLogo = trim((string) ($siteSettings['site_logo'] ?? ''));
        $sameAs = self::sanitizeSameAs(self::parseSameAsList($siteSettings['organization_same_as'] ?? ''), $homeUrl);

        $websiteId = $homeUrl.'#website';
        $orgId = $homeUrl.'#organization';
        $webpageId = $articleUrl.'#webpage';
        $articleId = $articleUrl.'#article';
        $breadcrumbId = $articleUrl.'#breadcrumb';

        $authorName = trim((string) ($article->author?->name ?? ''));
        $authorUrl = self::normalizeHttpUrl((string) ($article->author?->website ?? ''));
        $authorId = $authorName !== ''
            ? $homeUrl.'#person-'.substr(sha1(mb_strtolower($authorName, 'UTF-8')), 0, 12)
            : null;

        $publishedAt = ($article->published_at ?? $article->created_at)?->toAtomString();
        $modifiedAt = ($article->updated_at ?? $article->published_at ?? $article->created_at)?->toAtomString();
        $headline = trim((string) $article->title);
        $articleDescription = trim($description);
        $coverImage = self::normalizeHttpUrl((string) ($article->cover_image ?? ''));

        $organizationNode = [
            '@type' => 'Organization',
            '@id' => $orgId,
            'name' => $siteName,
            'url' => $homeUrl,
            'description' => $siteDescription !== '' ? $siteDescription : null,
            'logo' => $siteLogo !== '' ? self::normalizeHttpUrl($siteLogo) : null,
            'sameAs' => $sameAs !== [] ? $sameAs : null,
        ];

        $websiteNode = [
            '@type' => 'WebSite',
            '@id' => $websiteId,
            'url' => $homeUrl,
            'name' => $siteName,
            'description' => $siteDescription !== '' ? $siteDescription : null,
            'publisher' => ['@id' => $orgId],
        ];

        $graph = [
            self::cleanNode($websiteNode),
            self::cleanNode($organizationNode),
        ];

        if ($authorId !== null) {
            $authorSameAs = $authorUrl !== null ? self::sanitizeSameAs([$authorUrl], $homeUrl) : [];
            $graph[] = self::cleanNode([
                '@type' => 'Person',
                '@id' => $authorId,
                'name' => $authorName,
                'url' => $aboutUrl,
                'worksFor' => ['@id' => $orgId],
                'sameAs' => $authorSameAs !== [] ? $authorSameAs : null,
            ]);
        }

        $breadcrumbItems = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $siteName,
                'item' => $homeUrl,
            ],
        ];
        if ($article->category && trim((string) $article->category->name) !== '') {
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => trim((string) $article->category->name),
                'item' => $urls->category($article->category),
            ];
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $headline,
                'item' => $articleUrl,
            ];
        } else {
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $headline,
                'item' => $articleUrl,
            ];
        }

        $graph[] = self::cleanNode([
            '@type' => 'BreadcrumbList',
            '@id' => $breadcrumbId,
            'itemListElement' => $breadcrumbItems,
        ]);

        $graph[] = self::cleanNode([
            '@type' => 'WebPage',
            '@id' => $webpageId,
            'url' => $articleUrl,
            'name' => $headline,
            'description' => $articleDescription !== '' ? $articleDescription : null,
            'isPartOf' => ['@id' => $websiteId],
            'mainEntity' => ['@id' => $articleId],
            'breadcrumb' => ['@id' => $breadcrumbId],
            'datePublished' => $publishedAt,
            'dateModified' => $modifiedAt,
        ]);

        $cleanTags = array_values(array_filter(array_map(
            static fn (mixed $tag): string => trim((string) $tag),
            $tags
        ), static fn (string $tag): bool => $tag !== ''));

        $mentions = self::entityMentions($article, $urls, $homeUrl, $orgId);
        $mentionRefs = [];
        foreach ($mentions as $mention) {
            $id = (string) ($mention['node']['@id'] ?? '');
            if ($id !== '' && ! in_array($id, $mentionRefs, true)) {
                $mentionRefs[] = $id;
            }
        }

        $graph[] = self::cleanNode([
            '@type' => in_array($type, self::ARTICLE_TYPES, true) ? $type : 'Article',
            '@id' => $articleId,
            'isPartOf' => ['@id' => $webpageId],
            'mainEntityOfPage' => ['@id' => $webpageId],
            'url' => $articleUrl,
            'headline' => $headline,
            'description' => $articleDescription !== '' ? $articleDescription : null,
            'image' => $coverImage,
            'datePublished' => $publishedAt,
            'dateModified' => $modifiedAt,
            'author' => $authorId !== null ? ['@id' => $authorId] : ['@id' => $orgId],
            'publisher' => ['@id' => $orgId],
            'articleSection' => $article->category?->name ? trim((string) $article->category->name) : null,
            'keywords' => $cleanTags !== [] ? $cleanTags : null,
            'mentions' => $mentionRefs !== [] ? array_map(static fn (string $id): array => ['@id' => $id], $mentionRefs) : null,
        ]);

        if ($mentions !== []) {
            $attached = app(EntitySurfaceDigest::class)->projector()
                ->attach(['@graph' => $graph], array_column($mentions, 'node'), $homeUrl);
            $graph = (array) ($attached['@graph'] ?? $graph);
        }

        return [
            '@context' => self::CONTEXT,
            '@graph' => $graph,
        ];
    }

    /**
     * 正文里确实点到名的门店/工厂：文章页因此和实体档案页形成双向引用，而不是各说各话。
     *
     * @return list<array{name:string, url:string, node:array<string, mixed>}>
     */
    private static function entityMentions(Article $article, SiteUrlGenerator $urls, string $homeUrl, string $orgId): array
    {
        if (! Schema::hasTable('local_entities')) {
            return [];
        }
        $text = trim(implode("\n", array_filter([
            (string) $article->title,
            (string) ($article->excerpt ?? ''),
            (string) ($article->content ?? ''),
        ], static fn (string $part): bool => trim($part) !== '')));
        if ($text === '') {
            return [];
        }
        $siteId = 0;
        if (function_exists('app') && app()->bound(CurrentSite::class)) {
            $siteId = (int) (app(CurrentSite::class)->profileId() ?? 0);
        }

        return app(EntitySurfaceDigest::class)->mentionsIn(
            $siteId,
            $text,
            static fn (LocalEntity $entity): string => $urls->url('/locations/'.$entity->slug),
            $homeUrl,
            $orgId,
        );
    }

    /**
     * 将任意 AI 生成的 JSON-LD（单节点或已包含 @graph）规范化为互联的 @graph 图谱，并补充缺失的基础节点。
     *
     * @param  array<string, mixed>  $rawSchema
     * @param  array<string, string>  $siteSettings
     * @return array<string, mixed>
     */
    public static function normalizeToGraph(
        array $rawSchema,
        Article $article,
        SiteUrlGenerator $urls,
        array $siteSettings = [],
    ): array {
        $base = self::forArticle(
            $article,
            $urls,
            $siteSettings,
            trim((string) ($article->excerpt ?: $article->meta_description)),
        );

        $homeUrl = rtrim($urls->home(), '/').'/';
        $articleUrl = $urls->article($article);
        $orgId = $homeUrl.'#organization';
        $webpageId = $articleUrl.'#webpage';
        $articleId = $articleUrl.'#article';

        $incomingNodes = [];
        if (isset($rawSchema['@graph']) && is_array($rawSchema['@graph'])) {
            $incomingNodes = $rawSchema['@graph'];
        } elseif (isset($rawSchema['@type'])) {
            $node = $rawSchema;
            unset($node['@context']);
            $incomingNodes = [$node];
        }

        $baseById = [];
        foreach ($base['@graph'] as $node) {
            if (is_array($node) && isset($node['@id'])) {
                $baseById[(string) $node['@id']] = $node;
            }
        }

        foreach ($incomingNodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $type = $node['@type'] ?? null;
            if ($type === 'Article' || $type === 'NewsArticle' || $type === 'BlogPosting') {
                $existingArticle = $baseById[$articleId] ?? [];
                $merged = array_replace($existingArticle, $node);
                $merged['@type'] = $type;
                $merged['@id'] = $articleId;
                $merged['mainEntityOfPage'] = ['@id' => $webpageId];
                $merged['isPartOf'] = ['@id' => $webpageId];
                $merged['publisher'] = ['@id' => $orgId];
                if (isset($existingArticle['author']) && is_array($existingArticle['author']) && isset($existingArticle['author']['@id'])) {
                    $merged['author'] = $existingArticle['author'];
                }
                $baseById[$articleId] = self::cleanNode($merged);

                continue;
            }

            if ($type === 'Organization' || $type === 'WebSite' || $type === 'WebPage' || $type === 'BreadcrumbList') {
                continue;
            }

            if (isset($node['sameAs']) && is_array($node['sameAs'])) {
                $cleanedSameAs = self::sanitizeSameAs($node['sameAs'], $homeUrl);
                if ($cleanedSameAs === []) {
                    unset($node['sameAs']);
                } else {
                    $node['sameAs'] = $cleanedSameAs;
                }
            }

            $cleaned = self::cleanNode($node);
            if ($cleaned !== [] && isset($cleaned['@type'])) {
                $nodeId = (string) ($cleaned['@id'] ?? ($articleUrl.'#'.strtolower((string) $cleaned['@type']).'-'.substr(sha1((string) json_encode($cleaned)), 0, 8)));
                $cleaned['@id'] = $nodeId;
                $baseById[$nodeId] = $cleaned;
            }
        }

        return [
            '@context' => self::CONTEXT,
            '@graph' => array_values($baseById),
        ];
    }

    /**
     * 过滤掉空字符串、null 以及递归清理空数组，避免 JSON-LD 残留无效字段。
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    public static function cleanNode(array $node): array
    {
        $cleaned = [];
        foreach ($node as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_array($value)) {
                $sub = self::cleanNode($value);
                if ($sub === []) {
                    continue;
                }
                $cleaned[$key] = $sub;

                continue;
            }
            $cleaned[$key] = $value;
        }

        return $cleaned;
    }

    /**
     * 过滤 sameAs：仅保留合法外部权威主页 URL，拒绝同域名链接、代码仓库/包/DOI 污染。
     *
     * @param  list<mixed>  $candidates
     * @return list<string>
     */
    public static function sanitizeSameAs(array $candidates, string $siteUrl): array
    {
        $siteHost = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));
        $clean = [];
        foreach ($candidates as $candidate) {
            $url = self::normalizeHttpUrl((string) $candidate);
            if ($url === null) {
                continue;
            }
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            if ($host === '' || ($siteHost !== '' && $host === $siteHost)) {
                continue;
            }
            if ($host === 'github.com' && ($path === '' || str_contains($path, '/'))) {
                continue;
            }
            if (in_array($host, ['doi.org', 'dx.doi.org', 'pypi.org', 'npmjs.com', 'www.npmjs.com'], true)) {
                continue;
            }
            if (! in_array($url, $clean, true)) {
                $clean[] = $url;
            }
        }

        return $clean;
    }

    /**
     * @return list<string>
     */
    private static function parseSameAsList(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded)));
        }

        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $raw) ?: [])));
    }

    private static function normalizeHttpUrl(string $raw): ?string
    {
        $url = trim($raw);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }
}
