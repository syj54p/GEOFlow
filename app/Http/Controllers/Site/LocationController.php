<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Services\LocalEntity\EntitySchemaProjector;
use App\Services\LocalEntity\EntitySurfaceDigest;
use App\Services\Site\SiteUrlGenerator;
use App\Support\LocalEntity\LocalEntityContract;
use App\Support\LocalEntity\LocalEntityValues;
use App\Support\Site\CurrentSite;
use App\Support\Site\SiteThemeViewResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * 线下实体（门店/工厂/服务网点）公开页：已发布快照的唯一线上出口。
 *
 * 只读 published 快照，草稿与归档一律 404，避免未核实资料被引擎抓取。
 */
class LocationController extends Controller
{
    private const SITEMAP_LIMIT = 2000;

    public function __construct(
        private readonly EntitySchemaProjector $projector,
        private readonly EntitySurfaceDigest $digest,
        private readonly SiteUrlGenerator $urls,
        private readonly CurrentSite $currentSite,
    ) {}

    public function index(): View
    {
        $entities = $this->query()->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->get();
        $homeUrl = $this->urls->home();

        $locations = [];
        $nodes = [];
        foreach ($entities as $entity) {
            $profile = $entity->publishedProfile();
            $url = $this->entityUrl((string) $entity->slug);
            $node = $this->projector->node($entity->kind, $profile, $url, $homeUrl);
            if ($node !== []) {
                $nodes[] = $node;
            }
            $locations[] = [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'kind_label' => $this->kindLabel((string) $entity->kind),
                'slug' => (string) $entity->slug,
                'url' => $url,
                'phone' => $this->projector->primaryPhone($profile),
                'address' => $this->projector->addressText($profile),
                'cities' => $this->projector->cities($profile),
                'is_primary' => (bool) $entity->is_primary,
            ];
        }

        return SiteThemeViewResolver::first('locations', [
            'activeNav' => 'locations',
            'pageTitle' => __('site.locations.title'),
            'pageDescription' => $locations === []
                ? (string) __('site.locations.empty')
                : (string) __('site.locations.meta_index', [
                    'count' => count($locations),
                    'names' => implode(', ', array_column(array_slice($locations, 0, 5), 'name')),
                ]),
            'pageOgType' => 'website',
            'canonicalUrl' => $this->entityListUrl(),
            'locations' => $locations,
            'structuredData' => $this->graph($this->itemList($locations), $nodes),
        ]);
    }

    public function show(string $slug): View
    {
        $entity = $this->query()->where('slug', $slug)->first();
        $profile = $entity instanceof LocalEntity ? $entity->publishedProfile() : [];
        $url = $entity instanceof LocalEntity ? $this->entityUrl((string) $entity->slug) : '';
        $node = $entity instanceof LocalEntity
            ? $this->projector->node($entity->kind, $profile, $url, $this->urls->home())
            : [];

        // 已发布但投影为空同样按 404 处理：没有可展示资料时不给引擎留薄页。
        if ($entity === null || $node === []) {
            abort(404);
        }

        $nearby = [];
        foreach ($this->query()->whereKeyNot($entity->getKey())
            ->orderByDesc('is_primary')->orderBy('sort_order')->limit(6)->get() as $sibling) {
            $nearby[] = [
                'name' => (string) $sibling->name,
                'kind_label' => $this->kindLabel((string) $sibling->kind),
                'url' => $this->entityUrl((string) $sibling->slug),
                'address' => $this->projector->addressText($sibling->publishedProfile()),
            ];
        }

        return SiteThemeViewResolver::first('location', [
            'activeNav' => 'locations',
            'pageTitle' => (string) $entity->name,
            'pageDescription' => $this->describe((string) $entity->name, $profile),
            'pageOgType' => 'place',
            'canonicalUrl' => $url,
            'entityName' => (string) $entity->name,
            'kindLabel' => $this->kindLabel((string) $entity->kind),
            'facts' => $this->facts($profile),
            'description' => (string) ($profile['identity']['identity.description'] ?? ''),
            'address' => $this->projector->addressText($profile),
            'phones' => $this->projector->allPhones($profile),
            'email' => (string) ($profile['contact']['contact.email'] ?? ''),
            'images' => array_slice((array) ($profile['media']['media.images'] ?? []), 0, 8),
            'mapUrl' => (string) ($profile['platforms']['platforms.map_url'] ?? ''),
            'platforms' => array_slice((array) ($profile['platforms']['platforms.same_as'] ?? []), 0, 8),
            'nearby' => $nearby,
            'structuredData' => $this->graph($this->breadcrumbs($url, (string) $entity->name), [$node]),
        ]);
    }

    private function query(): Builder
    {
        return LocalEntity::query()
            ->forSite((int) ($this->currentSite->profileId() ?? 0))
            ->published();
    }

    /**
     * 门店页自己的 sitemap 出口：文章分片带配额与版本清单，实体页数量小但要随发布即时变化，
     * 塞进文章分片会在托管站/分片路径下被漏掉，单列一份最省事。
     */
    public function sitemap(): Response
    {
        if ($this->currentSite->isHosted()
            && $this->currentSite->profile()?->indexing_status !== HostedSiteProfile::INDEXING_INDEX) {
            abort(404);
        }

        $siteId = (int) ($this->currentSite->profileId() ?? 0);
        $urls = $this->digest->sitemapEntries(
            $siteId,
            fn (LocalEntity $entity): string => $this->entityUrl((string) $entity->slug),
            self::SITEMAP_LIMIT,
        );
        $lastmodRaw = LocalEntity::query()->forSite($siteId)->published()->max('published_at');
        array_unshift($urls, ['loc' => $this->entityListUrl(), 'lastmod' => $lastmodRaw === null ? null : Carbon::parse($lastmodRaw)->toAtomString()]);

        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $body .= '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                .($url['lastmod'] !== null ? '<lastmod>'.htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>' : '').'</url>'."\n";
        }
        $body .= '</urlset>'."\n";

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    private function kindLabel(string $kind): string
    {
        $label = __('site.locations.kind.'.$kind);

        return str_starts_with($label, 'site.locations.kind.') ? LocalEntityContract::kindLabel($kind, $this->locale()) : $label;
    }

    private function locale(): string
    {
        return str_starts_with((string) app()->getLocale(), 'zh') ? 'zh' : 'en';
    }

    /**
     * 摘要行是给内容注入与后台预览用的固定口径，公开页改为按语言包渲染，避免英文站出现中文标签。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<array{label:string,value:string}>
     */
    private function facts(array $profile): array
    {
        $facts = [];
        $address = $this->projector->addressText($profile);
        if ($address !== '') {
            $facts[] = ['label' => __('site.locations.fact_address'), 'value' => $address];
        }
        $phones = $this->projector->allPhones($profile);
        if ($phones !== []) {
            $facts[] = ['label' => __('site.locations.fact_phone'), 'value' => implode(' / ', $phones)];
        }
        foreach ($this->localizedHours($profile) as $line) {
            $facts[] = ['label' => __('site.locations.fact_hours'), 'value' => $line];
        }
        $cities = $this->projector->cities($profile);
        if ($cities !== []) {
            $facts[] = ['label' => __('site.locations.fact_areas'), 'value' => implode(', ', $cities)];
        }
        $price = trim((string) ($profile['offer']['offer.price_range'] ?? ''));
        if ($price !== '') {
            $facts[] = ['label' => __('site.locations.fact_price'), 'value' => $price];
        }

        return $facts;
    }

    /**
     * 公开页的营业时间按语言包渲染：投影器只管「哪些天 + 哪个时段」，措辞归表面。
     * 沿用 hoursText() 会把「营业时间：周一」带进英文站，和同页其它本地化标签自相矛盾。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    private function localizedHours(array $profile): array
    {
        $labels = [];
        foreach (LocalEntityValues::DAYS as $day) {
            $labels[$day] = (string) __('site.locations.day.'.$day);
        }

        return $this->projector->hoursLines(
            $profile,
            $labels,
            (string) __('site.locations.day.every'),
            (string) __('site.locations.day_sep'),
        );
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function describe(string $name, array $profile): string
    {
        $bits = [];
        $address = $this->projector->addressText($profile);
        if ($address !== '') {
            $bits[] = $address;
        }
        $phone = $this->projector->primaryPhone($profile);
        if ($phone !== null) {
            $bits[] = $phone;
        }
        $cities = $this->projector->cities($profile);
        if ($cities !== []) {
            $bits[] = __('site.locations.serves', ['areas' => implode(', ', array_slice($cities, 0, 4))]);
        }
        if ($bits === []) {
            return $name;
        }

        return $name.' · '.implode(' · ', $bits);
    }

    /**
     * @param  array<string, mixed>|null  $head
     * @param  list<array<string, mixed>>  $entityNodes
     * @return array<string, mixed>
     */
    private function graph(?array $head, array $entityNodes): array
    {
        $nodes = $head === null ? [] : [$head];
        foreach ($entityNodes as $node) {
            $nodes[] = $node;
        }
        if ($nodes === []) {
            return [];
        }

        return ['@context' => 'https://schema.org', '@graph' => $nodes];
    }

    /** @param  list<array<string, mixed>>  $locations @return array<string, mixed>|null */
    private function itemList(array $locations): ?array
    {
        if ($locations === []) {
            return null;
        }
        $items = [];
        foreach ($locations as $position => $location) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position + 1,
                'url' => (string) $location['url'],
                'name' => (string) $location['name'],
            ];
        }

        return [
            '@type' => 'ItemList',
            '@id' => rtrim($this->entityListUrl(), '/').'#list',
            'name' => __('site.locations.title'),
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private function breadcrumbs(string $url, string $name): array
    {
        return [
            '@type' => 'BreadcrumbList',
            '@id' => rtrim($url, '/').'#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => __('site.locations.breadcrumb_home'), 'item' => $this->urls->home()],
                ['@type' => 'ListItem', 'position' => 2, 'name' => __('site.locations.title'), 'item' => $this->entityListUrl()],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => $url],
            ],
        ];
    }

    private function entityListUrl(): string
    {
        return $this->urls->url('/locations');
    }

    private function entityUrl(string $slug): string
    {
        return $this->urls->url('/locations/'.$slug);
    }
}
