<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LocalEntity;
use App\Services\LocalEntity\LocalEntityService;
use App\Support\LocalEntity\LocalEntityContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 公开门店页是实体档案唯一的线上出口：只读已发布快照、只出本站实体、结构化数据必须能解析。
 */
class SiteLocationPageTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::query()->create([
            'username' => 'le-site',
            'password' => 'safe-password-123',
            'email' => 'le-site@example.test',
            'display_name' => '实体管理员',
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    public function test_locations_index_lists_only_published_entities(): void
    {
        $this->entity('朝阳大悦城店', 'chaoyang-store');
        $this->entity('望京工厂', 'wangjing-factory', ['kind' => 'factory']);
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);
        $this->entity('已关停的网点', 'closed-desk', ['status' => 'archived']);

        $response = $this->get('/locations')->assertOk()
            ->assertSee('朝阳大悦城店')
            ->assertSee('望京工厂')
            ->assertDontSee('筹备中的新店')
            ->assertDontSee('已关停的网点')
            ->assertSee('tel:01088886666', false);

        $graph = $this->structuredData($response->getContent());
        $itemList = $this->node($graph, 'ItemList');
        $this->assertNotNull($itemList, '列表页必须给出 ItemList 节点');
        $this->assertSame(2, (int) $itemList['numberOfItems']);
        $urls = array_column((array) $itemList['itemListElement'], 'url');
        foreach ($urls as $url) {
            $this->assertMatchesRegularExpression('#/locations/(chaoyang-store|wangjing-factory)$#', $url);
        }
        $withAddress = array_values(array_filter(
            $graph,
            static fn (array $node): bool => isset($node['address']['streetAddress']) && ($node['address']['streetAddress'] ?? '') !== ''
        ));
        $this->assertCount(2, $withAddress, '列表页的每个门店节点都要带完整地址');
    }

    public function test_entity_page_renders_the_published_facts_and_a_parsable_graph(): void
    {
        // 取本站地址而非写死域名：过滤器的判定依据是「是不是本站」，写死就只在装机那台机器上成立。
        $selfLink = rtrim((string) config('app.url'), '/').'/locations/other';
        $this->entity('朝阳大悦城店', 'chaoyang-store', [
            'platforms.same_as' => ['https://www.dianping.com/shop/123', $selfLink],
        ]);

        $response = $this->get('/locations/chaoyang-store')->assertOk()
            ->assertSee('朝阳大悦城店')
            ->assertSee('朝阳路 8 号 1 层 101')
            ->assertSee('09:00-21:00')
            ->assertSee('rel="nofollow noopener"', false);

        $this->assertMatchesRegularExpression(
            '#<link rel="canonical" href="[^"]+/locations/chaoyang-store">#',
            $response->getContent()
        );

        $graph = $this->structuredData($response->getContent());
        $node = $this->node($graph, 'BreadcrumbList');
        $this->assertNotNull($node, '门店页必须挂面包屑，避免孤立节点');
        $this->assertCount(3, (array) $node['itemListElement']);

        $business = $this->entityNode($graph);
        $this->assertSame('朝阳大悦城店', $business['name']);
        $this->assertSame('01088886666', $business['telephone']);
        $this->assertSame('朝阳路 8 号 1 层 101', $business['address']['streetAddress']);
        $this->assertSame('CN', $business['address']['addressCountry']);
        $this->assertContains('LocalBusiness', (array) $business['@type']);
        $this->assertNotEmpty($business['openingHoursSpecification']);
        $this->assertSame('09:00', $business['openingHoursSpecification'][0]['opens']);
        $this->assertSame('https://www.dianping.com/shop/123', $business['sameAs'][0]);
        $this->assertCount(1, (array) $business['sameAs'], '本站链接不得混进 sameAs');
        $this->assertStringNotContainsString('aggregateRating', (string) json_encode($business, JSON_UNESCAPED_SLASHES));
    }

    public function test_unpublished_and_foreign_site_entities_return_404(): void
    {
        $this->entity('筹备中的新店', 'pending-store', ['status' => 'draft']);
        $this->entity('已关停的网点', 'closed-desk', ['status' => 'archived']);
        $this->entity('托管站门店', 'hosted-store', ['site_id' => 99]);

        $this->get('/locations/pending-store')->assertNotFound();
        $this->get('/locations/closed-desk')->assertNotFound();
        $this->get('/locations/hosted-store')->assertNotFound();
        $this->get('/locations/does-not-exist')->assertNotFound();

        $this->get('/locations')->assertOk()->assertDontSee('托管站门店');
    }

    public function test_the_live_page_keeps_the_published_snapshot_after_draft_edits(): void
    {
        $entity = $this->entity('朝阳大悦城店', 'chaoyang-store');

        app(LocalEntityService::class)->update($entity, [
            'identity.name' => '朝阳大悦城店（改名）',
            'location.street' => '建国路 88 号 3 号楼',
            'location.locality' => '北京',
            'location.country' => 'CN',
            'hours.spec' => [['days' => ['monday'], 'opens' => '10:00', 'closes' => '22:00']],
            'contact.phones' => ['13800138000'],
        ], $this->admin);
        $this->assertTrue($entity->refresh()->hasUnpublishedChanges());

        $html = $this->get('/locations/chaoyang-store')->assertOk()->getContent();
        $this->assertStringNotContainsString('13800138000', $html, '未发布的改动不能泄漏到线上');
        $this->assertStringNotContainsString('建国路', $html);
        $this->assertStringContainsString('朝阳路 8 号 1 层 101', $html);

        $business = $this->entityNode($this->structuredData($html));
        $this->assertSame('01088886666', $business['telephone']);
        $this->assertSame('朝阳大悦城店', $business['name']);
    }

    public function test_the_index_renders_an_honest_empty_state(): void
    {
        $response = $this->get('/locations')->assertOk();

        $this->assertStringNotContainsString('ItemList', $response->getContent(), '没有实体时不要伪造列表节点');
        $this->assertStringNotContainsString('application/ld+json', $response->getContent());
    }

    /**
     * 英文站的门店页必须整页本地化：营业时间原先直接吃投影器的中文口径，导致同一页一半英文一半中文。
     */
    public function test_the_entity_page_localizes_its_public_labels(): void
    {
        $this->entity('Chaoyang Store', 'chaoyang-store');
        config(['geoflow.public_locale' => 'en']);

        $html = $this->get('/locations/chaoyang-store')->assertOk()->getContent();

        $this->assertStringContainsString('Mon-Fri 09:00-21:00', $html);
        foreach (['营业时间：', '服务范围：', '地址：', '周一'] as $chinese) {
            $this->assertStringNotContainsString($chinese, $html, '英文站漏出硬编码中文标签：'.$chinese);
        }

        // 摘要行里的区域清单靠 :areas 占位符注入，语言包缺占位符时会被静默丢掉。
        $this->assertMatchesRegularExpression('#<meta name="description" content="[^"]*Service area: 北京[^"]*"#', $html);
    }

    public function test_the_index_meta_description_names_the_published_locations(): void
    {
        $this->entity('Chaoyang Store', 'chaoyang-store');
        $this->entity('Wangjing Factory', 'wangjing-factory', ['kind' => 'factory']);
        config(['geoflow.public_locale' => 'en']);

        $html = $this->get('/locations')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#Find our 2 stores[^"]*\(Chaoyang Store, Wangjing Factory\)#', $html);
        $this->assertStringNotContainsString(':count', $html);
        $this->assertStringNotContainsString(':names', $html);
    }

    public function test_the_header_links_locations_only_when_an_entity_is_published(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-nav-item="locations"', $html, '一家已发布门店都没有时不挂空栏目');

        $this->entity('朝阳大悦城店', 'chaoyang-store');

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.rtrim((string) config('app.url'), '/').'/locations"', $html);
        $this->assertSame(0, preg_match('#data-nav-item="locations"[^>]+aria-current#', $html), '首页上门店入口不该标当前页');

        $detail = $this->get('/locations/chaoyang-store')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#data-nav-item="locations"[^>]+aria-current="page"#', $detail, '停在门店页时导航要标出当前栏目');
    }

    /**
     * 默认导航局部自带样式，公共局部必须让位，否则同一入口在桌面/移动导航里各出现两遍。
     */
    public function test_the_default_header_renders_the_locations_entry_once_per_navigation(): void
    {
        $html = view('site.partials.header', [
            'siteName' => 'GEOFlow',
            'siteLogo' => '',
            'navCategories' => [],
            'hasLocationNav' => true,
        ])->render();

        $this->assertSame(2, substr_count($html, 'data-nav-item="locations"'), '桌面与移动导航各一处');
        $this->assertStringNotContainsString('location-nav-link', $html, '自带样式的导航不应再吞掉公共局部的裸链接');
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

        $service = app(LocalEntityService::class);
        $entity = $service->create($facets + [
            'kind' => (string) ($overrides['kind'] ?? LocalEntityContract::KIND_STORE),
            'slug' => $slug,
            'site_id' => (int) ($overrides['site_id'] ?? 0),
        ], $this->admin, (int) ($overrides['site_id'] ?? 0));

        if ($status !== 'draft') {
            $service->publish($entity, $this->admin);
        }
        if ($status === 'archived') {
            $service->archive($entity, $this->admin);
        }

        return $entity->refresh();
    }

    /**
     * 取页面里的 JSON-LD 并真正解析：序列化被 HTML 转义破坏时，这里会直接失败。
     *
     * @return list<array<string, mixed>>
     */
    private function structuredData(string $html): array
    {
        $nodes = [];
        if (preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches)) {
            foreach ($matches[1] as $block) {
                $decoded = json_decode(html_entity_decode($block, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), true);
                $this->assertIsArray($decoded, 'JSON-LD 必须可被引擎解析：'.substr($block, 0, 160));
                foreach ((array) ($decoded['@graph'] ?? [$decoded]) as $node) {
                    if (is_array($node)) {
                        $nodes[] = $node;
                    }
                }
            }
        }

        $this->assertNotEmpty($nodes, '页面缺少 JSON-LD 节点');

        return $nodes;
    }

    /**
     * @param  list<array<string, mixed>>  $graph
     * @return array<string, mixed>|null
     */
    private function node(array $graph, string $type): ?array
    {
        foreach ($graph as $node) {
            if (in_array($type, (array) ($node['@type'] ?? []), true)) {
                return $node;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $graph
     * @return array<string, mixed>
     */
    private function entityNode(array $graph): array
    {
        $node = $this->node($graph, 'LocalBusiness');
        $this->assertNotNull($node, '门店页必须输出 LocalBusiness 节点');

        return $node;
    }
}
