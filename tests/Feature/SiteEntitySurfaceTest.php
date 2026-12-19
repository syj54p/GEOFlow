<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Models\LocalEntity;
use App\Models\SiteSetting;
use App\Services\GeoFlow\WorkerExecutionService;
use App\Services\LocalEntity\EntitySurfaceDigest;
use App\Services\LocalEntity\LocalEntityService;
use App\Services\Site\SiteUrlGenerator;
use App\Support\LocalEntity\LocalEntityContract;
use App\Support\Site\SchemaGraphBuilder;
use App\Support\Site\SiteSettingsBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 线下实体要出现在「引擎会读」的表面上：llms.txt 的事实段、sitemap 的入口、独立的门店 sitemap。
 * 这些出口与门店页共用同一份已发布快照，草稿与未核实资料一律不外露。
 */
class SiteEntitySurfaceTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::query()->create([
            'username' => 'le-surface',
            'password' => 'safe-password-123',
            'email' => 'le-surface@example.test',
            'display_name' => '实体投放',
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    public function test_llms_txt_carries_the_published_offline_facts_and_stays_in_budget(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => LocalEntityContract::KIND_FACTORY]);
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);

        $body = $this->get('/llms.txt')->assertOk()->getContent();

        $this->assertStringContainsString('## Offline Locations', $body);
        $this->assertStringNotContainsString('实体门店：朝阳大悦城店 |', $body, '行首已给出名称，事实里不要再重复一遍');
        $this->assertStringNotContainsString('北京市 北京', $body, '行政归属重复会污染 NAP 文本');
        $this->assertStringContainsString('- [Locations](', $body);
        $this->assertStringContainsString('朝阳大悦城店', $body);
        $this->assertStringContainsString('朝阳路 8 号 1 层 101', $body);
        $this->assertStringContainsString('01088886666', $body);
        $this->assertStringContainsString('望京工厂', $body);
        $this->assertStringNotContainsString('筹备中的新店', $body, '未发布资料不能进 llms.txt');
        $this->assertMatchesRegularExpression('#Authoritative page: \S+/locations/chaoyang-store#', $body);
        // llms.txt 通篇英文，实体段的标签得跟着走，否则英文站喂给引擎的是半中半英的「事实」。
        $this->assertStringContainsString('(Store): ', $body);
        $this->assertStringContainsString('(Factory): ', $body);
        $this->assertStringContainsString('Address: 北京市 朝阳路 8 号 1 层 101', $body);
        $this->assertStringContainsString('Hours: Mon-Fri ', $body);
        $this->assertStringContainsString('Service areas: ', $body);
        $this->assertStringNotContainsString('地址：', $body, '英文表面不能漏出中文标签');
        $this->assertStringNotContainsString('营业时间：', $body);
        $this->assertStringNotContainsString('服务范围：', $body);
        $this->assertStringNotContainsString('实体门店：', $body);
        $this->assertLessThanOrEqual(15360, strlen($body), 'llms.txt 体积预算');

        $full = $this->get('/llms-full.txt')->assertOk()->getContent();
        $this->assertStringContainsString('## Offline Locations', $full);
        $this->assertStringNotContainsString('筹备中的新店', $full);
    }

    public function test_llms_txt_omits_the_entity_section_when_nothing_is_published(): void
    {
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);

        $body = $this->get('/llms.txt')->assertOk()->getContent();

        $this->assertStringNotContainsString('## Offline Locations', $body);
        $this->assertStringNotContainsString('- [Locations](', $body);
    }

    public function test_the_inline_sitemap_lists_locations_for_both_txt_and_xml(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);

        $text = $this->get('/sitemap.txt')->assertOk()->getContent();
        $this->assertStringContainsString('/locations', $text);
        $this->assertStringContainsString('/locations/chaoyang-store', $text);
        $this->assertStringNotContainsString('pending-store', $text);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringContainsString('/locations/chaoyang-store', $xml);
        $this->assertStringNotContainsString('pending-store', $xml);
        $this->assertStringNotContainsString('/sitemaps/locations.xml', $xml, '内联清单已含门店页，不应再挂独立分片');
    }

    public function test_the_sitemap_index_references_the_locations_shard_once_it_takes_over(): void
    {
        config(['geoflow.hosted_sites.sitemap_url_limit' => 2]);
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => LocalEntityContract::KIND_FACTORY]);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<sitemapindex', $xml);
        $this->assertStringContainsString('/sitemaps/pages-1.xml', $xml);
        $this->assertStringContainsString('/sitemaps/locations.xml', $xml);
    }

    public function test_the_locations_sitemap_is_well_formed_and_only_exposes_published_pages(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => LocalEntityContract::KIND_FACTORY]);
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);
        $this->entity('已关停的网点', 'closed-desk', ['status' => 'archived']);

        $response = $this->get('/sitemaps/locations.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $body);
        $this->assertSame(3, substr_count($body, '<loc>'), '门店列表页 + 两个已发布实体');
        $this->assertStringContainsString('/locations', $body);
        $this->assertStringContainsString('/locations/chaoyang-store', $body);
        $this->assertStringContainsString('<lastmod>', $body);
        $this->assertStringNotContainsString('pending-store', $body);
        $this->assertStringNotContainsString('closed-desk', $body);
    }

    public function test_the_generation_prompt_reuses_the_published_facts_and_stays_site_scoped(): void
    {
        $digest = app(EntitySurfaceDigest::class);
        $facts = fn (int $siteId): string => $digest->promptFacts(
            $siteId,
            fn (LocalEntity $entity): string => 'https://jiakeyuan.test/locations/'.$entity->slug,
        );

        $this->assertSame('', $facts(0), '没有已发布实体时不要给提示词加料');

        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('托管站门店', 'hosted-store', ['site_id' => 7]);

        $block = $facts(0);
        $this->assertStringContainsString('【线下实体档案', $block);
        $this->assertStringContainsString('朝阳大悦城店', $block);
        $this->assertStringContainsString('朝阳路 8 号 1 层 101', $block);
        $this->assertStringContainsString('01088886666', $block);
        $this->assertStringContainsString('09:00-21:00', $block);
        $this->assertStringContainsString('https://jiakeyuan.test/locations/chaoyang-store', $block);
        $this->assertStringNotContainsString('托管站门店', $block, '主站生成不该引用托管站实体');
        $this->assertStringNotContainsString('北京市 北京', $block);

        $hosted = $facts(7);
        $this->assertStringContainsString('托管站门店', $hosted);
        $this->assertStringNotContainsString('朝阳大悦城店', $hosted);
    }

    public function test_the_worker_prompt_builds_facts_from_the_target_site_key(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('托管站门店', 'hosted-store', ['site_id' => 7]);

        $service = app(WorkerExecutionService::class);
        $method = new ReflectionMethod($service, 'buildContentPrompt');
        $method->setAccessible(true);
        $render = fn (string $siteKey): string => (string) $method->invoke(
            $service, '北京门店怎么选？', '北京 门店', '请写一篇文章。', '', '', $siteKey
        );

        $primary = $render('primary');
        $this->assertStringContainsString('【线下实体档案', $primary, '队列生成的正文必须吃后台已核实的实体事实');
        $this->assertStringContainsString('朝阳大悦城店', $primary);
        $this->assertStringContainsString('朝阳路 8 号 1 层 101', $primary);
        $this->assertStringContainsString('/locations/chaoyang-store', $primary);
        $this->assertStringContainsString('只能原样使用', $primary);
        $this->assertStringNotContainsString('托管站门店', $primary, '主站任务不能引用托管站实体');
        $this->assertStringNotContainsString('北京市 北京', $primary);

        $hosted = $render('hosted:7');
        $this->assertStringContainsString('托管站门店', $hosted);
        $this->assertStringNotContainsString('朝阳大悦城店', $hosted);
    }

    public function test_site_keys_map_to_entity_ownership_without_a_request(): void
    {
        $this->assertSame(0, EntitySurfaceDigest::siteIdFromKey('primary'));
        $this->assertSame(0, EntitySurfaceDigest::siteIdFromKey(''));
        $this->assertSame(0, EntitySurfaceDigest::siteIdFromKey('hosted:0'));
        $this->assertSame(12, EntitySurfaceDigest::siteIdFromKey('hosted:12'));
        $this->assertSame(0, EntitySurfaceDigest::siteIdFromKey('hosted:12abc'));
        $this->assertSame(rtrim((string) config('geoflow.site_url', config('app.url')), '/'), app(EntitySurfaceDigest::class)->baseUrlFor(0));
    }

    /**
     * 文章图谱与实体档案页要互链：正文点名的门店进 @graph，并在 Article.mentions 与 Organization.location 上留下引用。
     * 没点名的实体不能凭空挂上，否则等于给引擎编造关联。
     */
    public function test_the_article_graph_mentions_only_the_entities_the_text_names(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => LocalEntityContract::KIND_FACTORY]);
        $this->entity('朝阳大悦城冰淇淋车', 'ice-cart', ['identity.alternate_name' => '朝阳大悦城店']);
        $this->entity('便利店', 'corner-shop');

        $urls = app(SiteUrlGenerator::class);
        $base = rtrim($urls->home(), '/');
        $store = $base.'/locations/chaoyang-store#local-business';
        $factory = $base.'/locations/wangjing-factory#local-business';
        $cart = $base.'/locations/ice-cart#local-business';
        $corner = $base.'/locations/corner-shop#local-business';

        $graph = (array) SchemaGraphBuilder::forArticle(
            $this->article('chaoyang-visit', '朝阳大悦城店周末营业到几点', '周末去朝阳大悦城店逛了逛，顺路看了楼下便利店，具体以门店档案页为准。'),
            $urls,
            ['site_name' => '加客源 GEO'],
        );
        $nodes = $this->nodesByType((array) $graph['@graph']);

        $this->assertArrayHasKey($store, $nodes['byId'], '正文点名的门店必须进入文章图谱');
        $this->assertSame('朝阳大悦城店', $nodes['byId'][$store]['name']);
        $this->assertSame($base.'/#organization', $nodes['byId'][$store]['parentOrganization']['@id'] ?? null, '门店要回指品牌主体');
        $this->assertArrayHasKey($cart, $nodes['byId'], '按别名点到的名也要挂进来');
        $this->assertArrayNotHasKey($factory, $nodes['byId'], '正文没点名的工厂不能凭空挂进来');
        $this->assertArrayNotHasKey($corner, $nodes['byId'], '两三个字的通名会命中大量正文噪声，不算点名');
        $this->assertSame([$store, $cart], array_column((array) ($nodes['article']['mentions'] ?? []), '@id'));
        $this->assertContains($store, array_column((array) ($nodes['organization']['location'] ?? []), '@id'), '品牌节点要反向引用被点名的门店');

        $silent = (array) SchemaGraphBuilder::forArticle(
            $this->article('no-mention', '行业观察：内容站的长期主义', '通篇不提任何一家门店，只谈行业节奏。'),
            $urls,
            ['site_name' => '加客源 GEO'],
        );
        $quiet = $this->nodesByType((array) $silent['@graph']);
        $this->assertArrayNotHasKey($store, $quiet['byId'], '没点名就不挂节点');
        $this->assertArrayNotHasKey('mentions', $quiet['article']);
        $this->assertArrayNotHasKey('location', $quiet['organization']);
    }

    /**
     * 主题模板要输出同一张图谱：文章与门店的互链只在兜底页生效等于没做，真实站点跑的是主题。
     * 三种模板形态各测一遍——24 个 NewsArticle 主题、1 个 Article 主题、1 个原本完全不带结构化数据的主题。
     */
    public function test_the_shipped_themes_render_the_graph_with_the_mentioned_entity(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => LocalEntityContract::KIND_FACTORY]);
        $this->article('chaoyang-visit', '朝阳大悦城店周末营业到几点', '周末去朝阳大悦城店逛了逛，具体以门店档案页为准。');

        $base = rtrim((string) config('geoflow.site_url', config('app.url')), '/');
        $store = $base.'/locations/chaoyang-store#local-business';
        $factory = $base.'/locations/wangjing-factory#local-business';

        foreach (['toutiao-news-20260426' => 'NewsArticle', 'geoflow-template-21-enterprise-signature' => 'Article', 'apple_support_clone' => 'NewsArticle'] as $theme => $type) {
            SiteSetting::query()->updateOrCreate(['setting_key' => 'active_theme'], ['setting_value' => $theme]);
            SiteSettingsBag::forget();

            $html = $this->get('/article/chaoyang-visit')->assertOk()->getContent();
            $this->assertStringContainsString('"@graph"', $html, $theme.' 仍在输出孤立节点，没走统一图谱');

            $nodes = $this->nodesByType($this->graphFrom($html));
            $this->assertSame($type, $nodes['article']['@type'] ?? null, $theme.' 的文章节点类型被主题意图改写了');
            $this->assertArrayHasKey($store, $nodes['byId'], $theme.' 的门店节点丢失');
            $this->assertArrayNotHasKey($factory, $nodes['byId'], $theme.' 挂进了正文没点名的工厂');
            $this->assertSame([$store], array_column((array) ($nodes['article']['mentions'] ?? []), '@id'), $theme.' 的 mentions 边丢了');
            $this->assertContains($store, array_column((array) ($nodes['organization']['location'] ?? []), '@id'), $theme.' 缺品牌到门店的反向引用');
            $this->assertArrayHasKey($base.'/#website', $nodes['byId'], $theme.' 缺 WebSite 锚点');
        }
    }

    /** 从渲染后的页面里取出 JSON-LD 图谱节点；页面可能带多个 script 块，只认含 @graph 的那份。 */
    private function graphFrom(string $html): array
    {
        preg_match_all(
            '#<script type="application/ld\+json">\s*(.*?)\s*</script>#s',
            $html,
            $matches,
        );
        foreach ($matches[1] ?? [] as $json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded) && is_array($decoded['@graph'] ?? null)) {
                return $decoded['@graph'];
            }
        }
        $this->fail('页面上没有可解析的 @graph JSON-LD');
    }

    /**
     * @param  list<array<string, mixed>>  $graph
     * @return array{byId:array<string,array<string,mixed>>, article:array<string,mixed>, organization:array<string,mixed>}
     */
    private function nodesByType(array $graph): array
    {
        $out = ['byId' => [], 'article' => [], 'organization' => []];
        foreach ($graph as $node) {
            if (! is_array($node)) {
                continue;
            }
            $type = (array) ($node['@type'] ?? []);
            $out['byId'][(string) ($node['@id'] ?? '')] = $node;
            if (array_intersect($type, ['Article', 'NewsArticle', 'BlogPosting']) !== []) {
                $out['article'] = $node;
            }
            if (in_array('Organization', $type, true)) {
                $out['organization'] = $node;
            }
        }

        return $out;
    }

    private function article(string $slug, string $title, string $content): Article
    {
        // 不能用 static 缓存：RefreshDatabase 每例重建库，缓存下来的分类/作者 id 在下一例已是幽灵行，
        // 插入 articles 直接撞外键。
        $category = Category::query()->firstOrCreate(['slug' => 'offline-entity'], ['name' => '线下实体']);
        $author = Author::query()->firstOrCreate(['name' => '实体观察员']);

        return Article::query()->create([
            'title' => $title,
            'slug' => $slug,
            'content' => $content,
            'excerpt' => mb_substr($content, 0, 60),
            'category_id' => $category->id,
            'author_id' => $author->id,
            'status' => 'published',
            'review_status' => 'approved',
            'published_at' => now()->subDay(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function entity(string $name, string $slug, array $overrides = []): LocalEntity
    {
        $status = (string) ($overrides['status'] ?? 'published');
        $facets = array_replace([
            'identity.name' => $name,
            'location.street' => '朝阳路 8 号 1 层 101',
            'location.locality' => '北京',
            'location.region' => '北京市',
            'location.country' => 'CN',
            'hours.spec' => [['days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'], 'opens' => '09:00', 'closes' => '21:00']],
            'contact.phones' => ['010-8888 6666'],
            'coverage.areas' => ['北京', '天津'],
        ], $overrides);
        unset($facets['status'], $facets['kind'], $facets['site_id']);
        $siteId = (int) ($overrides['site_id'] ?? 0);

        $service = app(LocalEntityService::class);
        $entity = $service->create($facets + [
            'kind' => (string) ($overrides['kind'] ?? LocalEntityContract::KIND_STORE),
            'slug' => $slug,
            'site_id' => $siteId,
        ], $this->admin, $siteId);

        if ($status !== 'draft') {
            $service->publish($entity, $this->admin);
        }
        if ($status === 'archived') {
            $service->archive($entity, $this->admin);
        }

        return $entity->refresh();
    }
}
