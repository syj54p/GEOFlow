<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Models\Topic;
use App\Services\LocalEntity\EntitySurfaceDigest;
use App\Services\Site\ArticlePermalinkService;
use App\Services\Site\SitemapManifest;
use App\Services\Site\SiteScopedArticleQuery;
use App\Services\Site\SiteUrlGenerator;
use App\Services\Site\UrlChangeService;
use App\Services\Topics\TopicReadModel;
use App\Services\Topics\TopicService;
use App\Services\Topics\TopicSitemapManifest;
use App\Services\Topics\TopicSiteSettings;
use App\Services\Topics\TopicViewBuilder;
use App\Support\Site\ArticleHtmlPresenter;
use App\Support\Site\CurrentSite;
use App\Support\Site\RobotsPolicy;
use App\Support\Site\SiteSettingsBag;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SiteDiscoveryController extends Controller
{
    public function __construct(
        private readonly CurrentSite $currentSite,
        private readonly SiteScopedArticleQuery $siteArticles,
        private readonly SiteUrlGenerator $urls,
        private readonly ArticlePermalinkService $articlePermalinks,
    ) {}

    public function robots(): Response
    {
        $settings = SiteSettingsBag::all();
        $aiPolicy = [];
        if (array_key_exists('ai_allow_search_bots', $settings)) {
            $aiPolicy['allow_search_bots'] = filter_var($settings['ai_allow_search_bots'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('ai_allow_training_bots', $settings)) {
            $aiPolicy['allow_training_bots'] = filter_var($settings['ai_allow_training_bots'], FILTER_VALIDATE_BOOLEAN);
        }

        return response(RobotsPolicy::render(
            $this->indexingAllowed(),
            $this->urls->sitemap(),
            $this->urls->sitemapText(),
            $aiPolicy,
        ), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    public function llms(): Response
    {
        return $this->renderLlmsDocument(fullArchive: false);
    }

    public function llmsFull(): Response
    {
        return $this->renderLlmsDocument(fullArchive: true);
    }

    private function renderLlmsDocument(bool $fullArchive): Response
    {
        $settings = SiteSettingsBag::all();
        $siteName = $this->textMapLine((string) ($settings['site_name'] ?? config('geoflow.site_name', config('app.name'))));
        $resolvedSiteName = $siteName !== '' ? $siteName : 'GEOFlow Site';
        $description = $this->textMapLine((string) ($settings['site_description'] ?? config('geoflow.site_description', '')));
        $homeUrl = $this->urls->home();
        $aboutUrl = $this->urls->about();

        // 线下实体走统一摘要口径：与门店页、sitemap、生成提示词读同一份已发布快照。
        $offlineLines = $this->offlineEntityLines($fullArchive);

        $lines = [
            '# '.$resolvedSiteName,
            '',
            '> '.($description !== ''
                ? $description.' Canonical domain: '.$homeUrl
                : 'Official knowledge and editorial index for '.$resolvedSiteName.' ('.$homeUrl.').'),
            '',
            '## Site',
            '',
            '- [Home]('.$homeUrl.'): The public site homepage and latest editorial overview.',
            '- [About]('.$aboutUrl.'): Canonical organization profile, editorial scope, and contact details.',
            '- [XML Sitemap]('.$this->urls->sitemap().'): Canonical URLs and verified last modification timestamps for search engines.',
            '- [Text Sitemap]('.$this->urls->sitemapText().'): One canonical URL per line for simple sitemap consumers.',
        ];

        if ($offlineLines !== []) {
            $lines[] = '- [Locations]('.$this->urls->url('/locations').'): Offline store and factory profiles with verified NAP facts.';
        }
        $lines[] = '';

        $articleLimit = $fullArchive ? 200 : 30;
        $topicLimit = $fullArchive ? 200 : 20;
        $byteBudget = $fullArchive ? 262144 : 14800;

        if ($this->indexingAllowed()) {
            $topics = app(TopicReadModel::class)->all($this->topicSiteKey(), [], $topicLimit);
            if ($topics->isNotEmpty()) {
                $lines[] = '## Topics';
                $lines[] = '';
                foreach ($topics as $topic) {
                    $topicDesc = $this->textMapLine(app(TopicReadModel::class)->description($topic));
                    $candidate = '- ['.$this->textMapLinkLabel($topic['title']).']('.$topic['url'].'): '
                        .($topicDesc !== '' ? $topicDesc : 'Curated topic hub.')
                        .(! empty($topic['modified_at']) ? ' Updated: '.$topic['modified_at'] : '');
                    if (! $fullArchive && strlen(implode("\n", $lines)) + strlen($candidate) > $byteBudget - 2200) {
                        break;
                    }
                    $lines[] = $candidate;
                }
                $lines[] = '';
            }
        }

        $lines[] = '## Articles';
        $lines[] = '';

        if (! $this->indexingAllowed()) {
            $lines[] = 'No articles are currently available for indexing.';
        } else {
            $articlesQuery = $this->withPermalinkRelations($this->siteArticles->query());
            if (! $fullArchive && Schema::hasColumn('articles', 'is_featured')) {
                $articlesQuery->orderByDesc('is_featured');
            }
            $articles = $articlesQuery
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit($articleLimit)
                ->get(['id', 'title', 'slug', 'excerpt', 'meta_description', 'content', 'category_id', 'created_at', 'published_at', 'updated_at']);

            if ($articles->isEmpty()) {
                $lines[] = 'No articles have been published yet.';
            } else {
                foreach ($articles as $article) {
                    $title = $this->textMapLine((string) $article->title);
                    $summary = $this->textMapLine((string) ($article->excerpt ?: $article->meta_description));
                    if ($summary === '') {
                        $summary = $this->textMapLine(ArticleHtmlPresenter::cardSummary($article, 160));
                    }

                    $notes = array_values(array_filter([
                        $summary,
                        $article->published_at ? 'Published: '.$article->published_at->utc()->toAtomString() : null,
                        $article->updated_at ? 'Updated: '.$article->updated_at->utc()->toAtomString() : null,
                    ]));
                    $line = '- ['.$this->textMapLinkLabel($title !== '' ? $title : (string) $article->slug).']('.$this->urls->article($article).')';
                    if ($notes !== []) {
                        $line .= ': '.implode(' ', $notes);
                    }
                    if (! $fullArchive && strlen(implode("\n", $lines)) + strlen($line) > $byteBudget - 900) {
                        break;
                    }
                    $lines[] = $line;
                }
            }
        }

        $lines[] = '';
        $lines[] = '## About / Canonical Entity';
        $lines[] = '';
        $lines[] = '- [Canonical Entity Home]('.$aboutUrl.'): Official entity profile for '.$resolvedSiteName.' ('.$homeUrl.').';
        $contactEmail = trim((string) ($settings['contact_email'] ?? ''));
        if ($contactEmail !== '') {
            $lines[] = '- Contact: '.$this->textMapLine($contactEmail);
        }

        if ($offlineLines !== []) {
            $lines[] = '';
            $lines[] = '## Offline Locations';
            $lines[] = '';
            $lines[] = 'Curated from published store/factory profiles. Each linked page is the authoritative record for its NAP facts.';
            foreach ($offlineLines as $line) {
                if (! $fullArchive && strlen(implode("\n", $lines)) + strlen($line) > $byteBudget - 600) {
                    break;
                }
                $lines[] = $line;
            }
        }

        if (! $fullArchive) {
            $lines[] = '';
            $lines[] = '## Optional';
            $lines[] = '';
            $lines[] = '- [Full Archive Index]('.$this->urls->llmsFull().'): Complete machine-readable archive of published articles and topic hubs.';
        }

        return $this->textResponse($this->deduplicateContentLines($lines));
    }

    /**
     * llms.txt 的线下实体段。与门店页、sitemap、正文生成提示词共用同一份已发布快照口径，
     * 避免「页面更新了、喂给引擎和模型的资料还是旧的」。
     *
     * @return list<string>
     */
    private function offlineEntityLines(bool $fullArchive): array
    {
        if (! Schema::hasTable('local_entities') || ! $this->indexingAllowed()) {
            return [];
        }

        return app(EntitySurfaceDigest::class)->llmsLines(
            (int) ($this->currentSite->profileId() ?? 0),
            fn (LocalEntity $entity): string => $this->urls->url('/locations/'.$entity->slug),
            $fullArchive ? 40 : 6,
        );
    }

    /**
     * 已发布实体页的 sitemap 条目（受内联限额约束）。
     *
     * @return list<array{loc:string, lastmod:?string}>
     */
    private function offlineEntities(int $limit = 2000): array
    {
        if (! Schema::hasTable('local_entities') || ! $this->indexingAllowed()) {
            return [];
        }

        return app(EntitySurfaceDigest::class)->sitemapEntries(
            (int) ($this->currentSite->profileId() ?? 0),
            fn (LocalEntity $entity): string => $this->urls->url('/locations/'.$entity->slug),
            $limit,
        );
    }

    public function sitemapText(): Response
    {
        $lines = [$this->urls->home()];
        if ($this->indexingAllowed()) {
            $articles = $this->withPermalinkRelations($this->siteArticles->query())
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get(['id', 'slug', 'category_id', 'created_at', 'updated_at']);
            foreach ($articles as $article) {
                $lines[] = $this->urls->article($article);
            }
        }

        if ($this->indexingAllowed()) {
            foreach (app(TopicReadModel::class)->all($this->topicSiteKey()) as $topic) {
                $lines[] = $topic['url'];
            }if (count($lines) > 1 && app(TopicReadModel::class)->all($this->topicSiteKey(), [], 1)->isNotEmpty()) {
                $lines[] = $this->urls->topics();
            }
        }

        $locations = $this->offlineEntities();
        if ($locations !== []) {
            $lines[] = $this->urls->url('/locations');
            foreach ($locations as $location) {
                $lines[] = $location['loc'];
            }
        }

        return $this->textResponse(array_values(array_unique($lines)));
    }

    public function sitemap(): Response
    {
        if ($this->currentSite->isHosted()) {
            $articleCount = $this->indexingAllowed() ? $this->siteArticles->query()->count() : 0;

            return $this->sitemapIndex($articleCount);
        }

        $urls = [];
        $locations = $this->offlineEntities();
        if ($this->indexingAllowed()) {
            $articleCount = $this->siteArticles->query()->count();
            if ($articleCount + 1 + $this->topicUrlCount() + count($locations) > $this->primarySitemapInlineLimit()) {
                return $this->sitemapIndex($articleCount);
            }

            $urls[] = ['loc' => $this->urls->home(), 'lastmod' => null];
            if ($this->currentSite->isCitySubsite()) {
                $urls[] = ['loc' => $this->urls->about(), 'lastmod' => $this->currentSite->citySubsite()?->updated_at?->toAtomString()];
            }
            $articles = $this->withPermalinkRelations($this->siteArticles->query())
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit($this->primarySitemapInlineLimit() - 1)
                ->get(['id', 'slug', 'category_id', 'created_at', 'updated_at']);
            $changedAt = $this->urlChangedAt();
            foreach ($articles as $article) {
                $urls[] = [
                    'loc' => $this->urls->article($article),
                    'lastmod' => $this->lastmod($article->updated_at, $changedAt),
                ];
            }
        }

        if ($this->indexingAllowed()) {
            foreach (app(TopicReadModel::class)->all($this->topicSiteKey()) as $topic) {
                $urls[] = ['loc' => $topic['url'], 'lastmod' => $topic['modified_at']];
            }if ($this->topicUrlCount() > 0) {
                $urls[] = ['loc' => $this->urls->topics(), 'lastmod' => null];
            }
        }

        if ($locations !== []) {
            $urls[] = ['loc' => $this->urls->url('/locations'), 'lastmod' => null];
            foreach ($locations as $location) {
                $urls[] = $location;
            }
        }

        return $this->urlSetResponse($urls);
    }

    public function sitemapShard(int $page): Response|StreamedResponse
    {
        abort_unless($page > 0, 404);

        $articleCount = $this->indexingAllowed() ? $this->siteArticles->query()->count() : 0;
        if ($this->currentSite->isPrimary()
            && $page === 1
            && $articleCount + 1 + $this->topicUrlCount() <= $this->primarySitemapInlineLimit()) {
            return $this->sitemap();
        }

        $site = $this->manifestSite();
        $manifests = app(SitemapManifest::class);
        $manifest = $manifests->current($site);
        abort_unless(
            $this->currentSite->isHosted()
                || $manifest !== null
                || $articleCount + 1 > $this->primarySitemapInlineLimit(),
            404,
        );
        $pageCount = $manifest['pages'] ?? $this->sitemapPageCount($articleCount);
        abort_if($page > $pageCount, 404);

        $urls = [];
        if ($this->indexingAllowed()) {
            if ($page === 1) {
                $urls[] = ['loc' => $this->urls->home(), 'lastmod' => null];
            }
            $urlLimit = $this->sitemapUrlLimit();
            if ($manifest === null && $articleCount <= 500) {
                $manifests->buildStep($site);
                $manifest = $manifests->current($site);
            }
            if ($manifest === null) {
                return response('', 503, ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
            }
            abort_unless(isset($manifest['boundaries'][$page - 1]), 404);
            $limit = $urlLimit - ($page === 1 ? 1 : 0);
            $articles = $this->withPermalinkRelations($this->siteArticles->query())
                ->orderBy('articles.id')
                ->where('articles.id', '>', $manifest['boundaries'][$page - 1])
                ->select(['id', 'slug', 'category_id', 'created_at', 'updated_at']);
            if (isset($manifest['boundaries'][$page])) {
                $articles->where('articles.id', '<=', $manifest['boundaries'][$page]);
            }
            $changedAt = $this->urlChangedAt();

            return response()->stream(function () use ($articles, $urls, $limit, $changedAt): void {
                echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
                foreach ($urls as $url) {
                    echo $this->urlXml($url);
                }
                foreach ($articles->lazyById(500, 'articles.id', 'id')->take($limit) as $article) {
                    echo $this->urlXml(['loc' => $this->urls->article($article), 'lastmod' => $this->lastmod($article->updated_at, $changedAt)]);
                }
                echo '</urlset>'."\n";
            }, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'no-cache, private']);
        }

        return $this->urlSetResponse($urls);
    }

    public function topicSitemapShard(int $page): Response
    {
        abort_unless($this->indexingAllowed() && $page > 0, 404);
        $site = $this->topicSiteKey();
        $manifest = app(TopicSitemapManifest::class)->current($site);
        if ($manifest === null) {
            return response('', 503, ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
        }
        abort_unless(isset($manifest['boundaries'][$page - 1]) && app(TopicSiteSettings::class)->get($site)['enabled'], 404);
        $query = Topic::query()->where('site_key', $site)->whereNotNull('public_revision_id')->where('id', '>', $manifest['boundaries'][$page - 1])->with('publicRevision.articles')->orderBy('id');
        $query->where('id', '<=', $manifest['boundaries'][$page] ?? $manifest['after']);
        abort_if(app(TopicReadModel::class)->all($site, [], 1)->isEmpty(), 404);
        $urls = [];
        if ($page === 1) {
            $urls[] = ['loc' => $this->urls->topics(), 'lastmod' => $manifest['lastmod']];
        }
        foreach ($query->lazy(100)->chunk(100) as $rows) {
            app(TopicViewBuilder::class)->withReadBatch($site, $rows, function () use ($rows, &$urls): void {
                foreach ($rows as $topic) {
                    $view = app(TopicService::class)->publicView($topic);
                    if ($view) {
                        $urls[] = ['loc' => $view['url'], 'lastmod' => $view['modified_at']];
                    }
                }
            });
        }

        return $this->urlSetResponse($urls);
    }

    private function topicSiteKey(): string
    {
        return app(TopicSiteSettings::class)->currentKey();
    }

    private function topicUrlCount(): int
    {
        if (! Schema::hasTable('topics') || ! app(TopicSiteSettings::class)->get($this->topicSiteKey())['enabled']) {
            return 0;
        }
        if (app(TopicReadModel::class)->all($this->topicSiteKey(), [], 1)->isEmpty()) {
            return 0;
        }
        $manifest = app(TopicSitemapManifest::class)->current($this->topicSiteKey());
        if ($manifest) {
            return $manifest['count'] > 0 ? $manifest['count'] + 1 : 0;
        }
        $count = Topic::query()->where('site_key', $this->topicSiteKey())->whereNotNull('public_revision_id')->count();

        return $count > 0 ? $count + 1 : 0;
    }

    private function sitemapIndex(int $articleCount): Response
    {
        $pageCount = $this->sitemapPageCount($articleCount);
        if ($articleCount > 500) {
            $manifest = app(SitemapManifest::class)->current($this->manifestSite());
            if ($manifest !== null) {
                $pageCount = $manifest['pages'];
            }
        }
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $body .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        if ($this->indexingAllowed()) {
            for ($page = 1; $page <= $pageCount; $page++) {
                $body .= '  <sitemap><loc>'.htmlspecialchars(
                    $this->urls->sitemapShard($page),
                    ENT_XML1 | ENT_QUOTES,
                    'UTF-8'
                ).'</loc></sitemap>'."\n";
            }
        }
        if ($this->indexingAllowed()) {
            $manifest = app(TopicSitemapManifest::class)->current($this->topicSiteKey());
            if ($this->topicUrlCount() > 0) {
                for ($page = 1; $page <= ($manifest['pages'] ?? max(1, (int) ceil($this->topicUrlCount() / $this->sitemapUrlLimit()))); $page++) {
                    $body .= '  <sitemap><loc>'.htmlspecialchars($this->urls->url('/sitemaps/topics-'.$page.'.xml'), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></sitemap>'."\n";
                }
            }
        }
        // 实体页独立成一份 sitemap：分片清单只覆盖文章，托管站走索引路径时否则会漏掉门店页。
        if ($this->offlineEntities(1) !== []) {
            $body .= '  <sitemap><loc>'.htmlspecialchars(
                $this->urls->url('/sitemaps/locations.xml'),
                ENT_XML1 | ENT_QUOTES,
                'UTF-8'
            ).'</loc></sitemap>'."\n";
        }
        $body .= '</sitemapindex>'."\n";

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /** @param list<array{loc:string,lastmod:?string}> $urls */
    private function urlSetResponse(array $urls): Response
    {
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $body .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $body .= $this->urlXml($url);
        }
        $body .= '</urlset>'."\n";

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    private function sitemapPageCount(int $articleCount): int
    {
        return max(1, (int) ceil(($articleCount + 1) / $this->sitemapUrlLimit()));
    }

    private function primarySitemapInlineLimit(): int
    {
        return min(5000, $this->sitemapUrlLimit());
    }

    private function withPermalinkRelations(Builder $query): Builder
    {
        if ($this->articlePermalinks->currentPatternUses('category')) {
            $query->with('category:id,slug');
        }

        return $query;
    }

    private function sitemapUrlLimit(): int
    {
        return min(50000, max(2, (int) config('geoflow.hosted_sites.sitemap_url_limit', 50000)));
    }

    private function indexingAllowed(): bool
    {
        if ($this->currentSite->isHosted()) {
            return $this->currentSite->profile()?->indexing_status === HostedSiteProfile::INDEXING_INDEX;
        }
        if ($this->currentSite->isCitySubsite()) {
            return (bool) $this->currentSite->citySubsite()?->isIndexable();
        }

        return true;
    }

    private function manifestSite(): array
    {
        return app(UrlChangeService::class)->sites($this->currentSite->isHosted() ? 'hosted' : 'primary', $this->currentSite->profile()?->distribution_channel_id)[0];
    }

    private function urlXml(array $url): string
    {
        return '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
            .($url['lastmod'] !== null ? '<lastmod>'.htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>' : '').'</url>'."\n";
    }

    private function urlChangedAt(): ?CarbonImmutable
    {
        if (! Schema::hasTable('url_change_scope_states')) {
            return null;
        }
        $scope = $this->currentSite->isHosted() ? 'hosted:'.$this->currentSite->profile()?->distribution_channel_id : 'primary';
        $value = DB::table('url_change_scope_states')->where('scope_key', $scope)->value('url_changed_at');

        return $value ? CarbonImmutable::parse($value) : null;
    }

    private function lastmod(?CarbonInterface $updated, ?CarbonImmutable $urlChanged): ?string
    {
        return ($urlChanged && (! $updated || $urlChanged->gt($updated)) ? $urlChanged : $updated)?->toAtomString();
    }

    /** @param list<string> $lines */
    private function textResponse(array $lines): Response
    {
        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    private function textMapLine(string $value): string
    {
        $value = trim(strip_tags($value));
        $value = preg_replace('/\s+/u', ' ', $value);

        return trim(is_string($value) ? $value : '');
    }

    /**
     * 仅对非空链接行去重，保留空行与重复的二级节间结构，避免破坏 Markdown 段落。
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function deduplicateContentLines(array $lines): array
    {
        $seenLinks = [];
        $result = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '- [')) {
                if (isset($seenLinks[$line])) {
                    continue;
                }
                $seenLinks[$line] = true;
            }
            $result[] = $line;
        }

        return $result;
    }

    private function textMapLinkLabel(string $value): string
    {
        return str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $this->textMapLine($value));
    }
}
