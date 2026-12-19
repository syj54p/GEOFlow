<?php

declare(strict_types=1);

namespace App\Services\LocalEntity;

use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Support\LocalEntity\LocalEntityContract;
use Illuminate\Support\Str;

/**
 * 实体快照对外部表面的统一投影：llms.txt、sitemap、AI 生成提示词共用同一份「已发布事实」取数口径。
 *
 * 每个出口各写一遍 NAP 拼接是线下实体优化最常见的失效方式——线上页改了、给模型的事实没改，
 * 生成的文章就会继续引用旧地址。这里把取数收在一处，出口只负责排版。
 */
final class EntitySurfaceDigest
{
    /** @var array<int, string> */
    private array $baseUrls = [];

    public function __construct(private readonly EntitySchemaProjector $projector) {}

    /** 出口需要把实体节点并入既有 @graph 时，共用同一个投影器，避免第二份拼法。 */
    public function projector(): EntitySchemaProjector
    {
        return $this->projector;
    }

    /**
     * @param  callable(LocalEntity):string  $urlFor
     * @return list<array{name:string, kind:string, kind_label:string, kind_label_en:string, url:string, lastmod:?string, summary:list<string>, facts_en:list<string>}>
     */
    public function cards(int $siteId, callable $urlFor, int $limit = 50): array
    {
        $entities = LocalEntity::query()
            ->forSite($siteId)
            ->published()
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get(['id', 'site_id', 'kind', 'name', 'slug', 'status', 'published_json', 'published_at']);

        $cards = [];
        foreach ($entities as $entity) {
            if (! $entity->isPublished()) {
                continue;
            }
            $profile = $entity->publishedProfile();
            $summary = $this->projector->summaryLines((string) $entity->kind, $profile);
            if ($summary === []) {
                continue;
            }
            $cards[] = [
                'name' => (string) $entity->name,
                'kind' => (string) $entity->kind,
                'kind_label' => LocalEntityContract::kindLabel((string) $entity->kind),
                'kind_label_en' => LocalEntityContract::kindLabel((string) $entity->kind, 'en'),
                'url' => (string) $urlFor($entity),
                'lastmod' => $entity->published_at?->toAtomString(),
                'summary' => $summary,
                'facts_en' => $this->projector->factLinesEn((string) $entity->kind, $profile),
            ];
        }

        return $cards;
    }

    /**
     * llms.txt 的线下实体段：只给引擎「事实 + 权威页」，不在文本档里重复整份档案。
     *
     * 该文件通篇英文，因此这里用英文口径的陈述行；喂正文模型的 promptFacts() 保持中文，
     * 两者取数同一份快照，只是排版语言不同。
     *
     * @param  callable(LocalEntity):string  $urlFor
     * @return list<string>
     */
    public function llmsLines(int $siteId, callable $urlFor, int $limit = 6): array
    {
        $lines = [];
        foreach ($this->cards($siteId, $urlFor, $limit) as $card) {
            $facts = array_map(fn (string $fact): string => $this->plain($fact), array_slice($card['facts_en'], 0, 4));
            $lines[] = '- '.$this->plain($card['name']).' ('.$card['kind_label_en'].'): '
                .implode(' | ', $facts)
                .' | Authoritative page: '.$card['url'];
        }

        return $lines;
    }

    /**
     * @param  callable(LocalEntity):string  $urlFor
     * @return list<array{loc:string, lastmod:?string}>
     */
    public function sitemapEntries(int $siteId, callable $urlFor, int $limit = 2000): array
    {
        $entries = [];
        foreach ($this->cards($siteId, $urlFor, $limit) as $card) {
            if ($card['url'] === '') {
                continue;
            }
            $entries[] = ['loc' => $card['url'], 'lastmod' => $card['lastmod']];
        }

        return $entries;
    }

    /**
     * 喂给正文模型的已核实事实。没有已发布实体时返回空串，保持纯内容站的提示词原样。
     *
     * @param  callable(LocalEntity):string  $urlFor
     */
    public function promptFacts(int $siteId, callable $urlFor, int $limit = 8): string
    {
        $blocks = [];
        foreach ($this->cards($siteId, $urlFor, $limit) as $card) {
            $blocks[] = '· '.$card['kind_label'].'「'.$card['name'].'」：'
                .implode('；', array_slice($card['summary'], 1))
                .'；'.$card['kind_label'].'档案页：'.$card['url'];
        }
        if ($blocks === []) {
            return '';
        }

        return "【线下实体档案（后台已人工核实并发布的线上快照）】\n"
            .implode("\n", $blocks)."\n"
            .'使用规则：正文中提到地址、电话、营业时间、服务范围、产能时，只能原样使用上面这些事实；'
            .'上面没有的信息就写「以门店档案页为准」或干脆不提，绝对不要编造或改写号码、门牌、时段。'
            .'一篇正文只主推与主题最相关的一家实体，其余分店用名称带过即可。';
    }

    /**
     * 正文确实点到名的已发布实体，供文章页 @graph 建立「文章—实体—档案页」互链。
     *
     * 只有名称或别名原样出现才算提及：按分类、按地域泛写的内容不该凭空挂上门店节点。
     *
     * @param  callable(LocalEntity):string  $urlFor
     * @return list<array{name:string, url:string, node:array<string, mixed>}>
     */
    public function mentionsIn(int $siteId, string $text, callable $urlFor, string $homeUrl = '', string $organizationId = '', int $limit = 3): array
    {
        $haystack = $this->mentionKey($text);
        if ($haystack === '') {
            return [];
        }

        $entities = LocalEntity::query()
            ->forSite($siteId)
            ->published()
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'site_id', 'kind', 'name', 'slug', 'status', 'published_json', 'published_at']);

        $matches = [];
        foreach ($entities as $entity) {
            if (! $entity->isPublished()) {
                continue;
            }
            $profile = $entity->publishedProfile();
            $alternate = $profile['identity']['identity.alternate_name'] ?? null;
            foreach ($this->mentionKeys((string) $entity->name, is_scalar($alternate) ? (string) $alternate : null) as $needle) {
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
                $url = (string) $urlFor($entity);
                $node = $this->projector->node((string) $entity->kind, $profile, $url, $homeUrl, $organizationId !== '' ? $organizationId : null);
                if ($node !== []) {
                    $matches[] = ['name' => (string) $entity->name, 'url' => $url, 'node' => $node];
                }
                break;
            }
            if (count($matches) >= max(1, $limit)) {
                break;
            }
        }

        return $matches;
    }

    /** 名称与别名归一为可匹配串；过短的名称会命中大量正文噪声，直接放弃。 */
    private function mentionKeys(string $name, ?string $alternate): array
    {
        $keys = [];
        foreach ([$name, $alternate] as $candidate) {
            $key = $this->mentionKey((string) $candidate);
            if (mb_strlen($key, 'UTF-8') >= 4 && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private function mentionKey(string $value): string
    {
        $normalized = strip_tags($value);
        $normalized = preg_replace('/\s+/u', '', mb_strtolower($normalized, 'UTF-8')) ?? '';

        return trim((string) $normalized, "·-—（）()「」");
    }

    /** 站点键（primary / hosted:{id}）转实体归属站点，0 表示主站。 */
    public static function siteIdFromKey(string $siteKey): int
    {
        if (preg_match('/^hosted:([1-9][0-9]{0,9})$/D', trim($siteKey), $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    /** 按实体归属站点取站点根地址；队列上下文里没有请求，因此只依赖配置与托管站档案。 */
    public function baseUrlFor(int $siteId): string
    {
        if (isset($this->baseUrls[$siteId])) {
            return $this->baseUrls[$siteId];
        }

        // 老档可能带不带斜杠两种形态，归一后缓存的必须是完整绝对根，否则拼出 http://hosthttp://host/locations。
        $configured = trim((string) config('geoflow.site_url', config('app.url')));
        if ($configured !== '' && ! preg_match('#^https?://#i', $configured)) {
            $configured = 'http://'.$configured;
        }
        $base = $siteId === 0
            ? $configured
            : (string) Str::of((string) HostedSiteProfile::query()->whereKey($siteId)->value('hostname'))->trim();
        if ($base !== '') {
            $base = preg_match('#^https?://#i', $base) === 1 ? $base : 'https://'.$base;
        }

        return $this->baseUrls[$siteId] = rtrim((string) $base, '/');
    }

    private function plain(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n", '|'], ' ', $value)) ?? '');
    }
}
