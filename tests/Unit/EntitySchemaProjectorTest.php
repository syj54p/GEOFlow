<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\LocalEntity\EntitySchemaProjector;
use PHPUnit\Framework\TestCase;

class EntitySchemaProjectorTest extends TestCase
{
    private EntitySchemaProjector $projector;

    private const ENTITY_URL = 'https://jiakeyuan.test/locations/chaoyang-store';

    protected function setUp(): void
    {
        $this->projector = new EntitySchemaProjector();
    }

    public function test_a_profile_without_a_name_projects_nothing(): void
    {
        $this->assertSame([], $this->projector->node('store', [], self::ENTITY_URL));
        $this->assertSame([], $this->projector->node('store', ['identity' => ['identity.name' => '   ']], self::ENTITY_URL));
    }

    public function test_node_projects_the_published_facts_onto_schema_org(): void
    {
        $node = $this->projector->node('store', $this->storeProfile(), self::ENTITY_URL, 'https://jiakeyuan.test/');

        $this->assertSame(['LocalBusiness', 'Store', 'Retail'], $node['@type']);
        $this->assertSame(self::ENTITY_URL.'#local-business', $node['@id']);
        $this->assertSame(self::ENTITY_URL, $node['url'], '@id 与 url 都以站点绝对地址给出');
        $this->assertSame('朝阳大悦城店', $node['name']);
        $this->assertSame('01088886666', $node['telephone'], '首个电话即权威号码');
        $this->assertSame('store@example.test', $node['email']);
        $this->assertSame('人均 80 元', $node['priceRange']);
        $this->assertSame('现金, 微信', $node['paymentAccepted']);
        $this->assertSame('2018-06', $node['foundingDate']);
        $this->assertSame(['@type' => 'Brand', 'name' => '加客源'], $node['brand']);
        $this->assertSame(['@type' => 'QuantitativeValue', 'value' => 26], $node['numberOfEmployees']);
        $this->assertSame('https://amap.test/poi/1', $node['hasMap']);
        $this->assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => '朝阳路 8 号 1 层 101',
            'addressLocality' => '北京',
            'addressRegion' => '北京市',
            'addressCountry' => 'CN',
        ], $node['address']);
        $this->assertArrayNotHasKey('aggregateRating', $node, '自评星级不属于可核实事实');
        $this->assertArrayNotHasKey('postalCode', $node['address'], '未声明的分面不得凭空出现');
    }

    public function test_coordinates_switch_to_a_service_circle_when_a_radius_is_declared(): void
    {
        $point = $this->projector->node('store', $this->storeProfile(), self::ENTITY_URL);
        $this->assertSame(['@type' => 'GeoCoordinates', 'latitude' => 39.90843, 'longitude' => 116.45785], $point['geo']);

        $circle = $this->projector->node('service_center', $this->storeProfile([
            'coverage.radius_km' => 30,
        ]), self::ENTITY_URL);
        $this->assertSame('GeoCircle', $circle['geo']['@type']);
        $this->assertSame('30 km', $circle['geo']['radius']);
    }

    public function test_areas_serve_as_administrative_areas_or_a_country_claim(): void
    {
        $profile = $this->storeProfile(['coverage.areas' => ['北京', '天津']]);
        $node = $this->projector->node('store', $profile, self::ENTITY_URL);
        $this->assertSame([
            ['@type' => 'AdministrativeArea', 'name' => '北京'],
            ['@type' => 'AdministrativeArea', 'name' => '天津'],
        ], $node['areaServed']);

        $nationwide = $this->projector->node('factory', $this->storeProfile([
            'coverage.areas' => [], 'coverage.nationwide' => true, 'hours.spec' => [],
        ]), self::ENTITY_URL);
        $this->assertSame([['@type' => 'Country', 'name' => 'CN']], $nationwide['areaServed']);
    }

    public function test_opening_hours_emit_schema_uris_and_drop_broken_slots(): void
    {
        $profile = $this->storeProfile([
            'hours.spec' => [
                ['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '21:00'],
                ['days' => [], 'opens' => '09:00', 'closes' => '18:00'],
                ['days' => ['friday'], 'opens' => '9am', 'closes' => '18:00'],
                ['days' => ['saturday'], 'opens' => '10:00', 'closes' => '22:00'],
            ],
        ]);
        $node = $this->projector->node('store', $profile, self::ENTITY_URL);

        $this->assertCount(2, $node['openingHoursSpecification']);
        $this->assertSame([
            'https://schema.org/Monday',
            'https://schema.org/Tuesday',
        ], $node['openingHoursSpecification'][0]['dayOfWeek']);
        $this->assertSame('09:00', $node['openingHoursSpecification'][0]['opens']);
        $this->assertSame('22:00', $node['openingHoursSpecification'][1]['closes']);

        $noHours = $this->projector->node('factory', $this->storeProfile(['hours.spec' => []]), self::ENTITY_URL);
        $this->assertArrayNotHasKey('openingHoursSpecification', $noHours);
    }

    public function test_same_as_only_keeps_external_platform_profiles(): void
    {
        $profile = $this->storeProfile([
            'platforms.same_as' => [
                'https://www.dianping.com/shop/123',
                'https://jiakeyuan.test/locations/other',
                'https://github.com/acme/repo',
                'javascript:alert(1)',
            ],
        ]);
        $node = $this->projector->node('store', $profile, self::ENTITY_URL, 'https://jiakeyuan.test/');

        $this->assertSame(['https://www.dianping.com/shop/123'], $node['sameAs']);
    }

    public function test_unlisted_schema_types_are_refused_and_parents_are_referenced(): void
    {
        $profile = $this->storeProfile(['identity.schema_types' => ['Restaurant', 'Bogus']]);
        $node = $this->projector->node('store', $profile, self::ENTITY_URL, '', 'https://jiakeyuan.test/#organization');

        $this->assertSame(['LocalBusiness', 'Store'], $node['@type']);
        $this->assertSame(['@id' => 'https://jiakeyuan.test/#organization'], $node['parentOrganization']);
    }

    public function test_attach_links_entities_to_the_organization_without_duplicating_nodes(): void
    {
        $node = $this->projector->node('store', $this->storeProfile(), self::ENTITY_URL);
        $graph = ['@graph' => [
            ['@id' => 'https://jiakeyuan.test/#website', '@type' => 'WebSite', 'url' => 'https://jiakeyuan.test/'],
            ['@id' => 'https://jiakeyuan.test/#organization', '@type' => 'Organization', 'name' => '加客源', 'location' => [['@id' => self::ENTITY_URL.'#local-business']]],
        ]];

        $once = $this->projector->attach($graph, [$node], 'https://jiakeyuan.test/');
        $twice = $this->projector->attach($once, [$node], 'https://jiakeyuan.test/');

        $this->assertCount(3, $twice['@graph'], '重复投影不应再追加一份实体节点');
        $this->assertSame([['@id' => self::ENTITY_URL.'#local-business']], $twice['@graph'][1]['location']);
        $this->assertSame(self::ENTITY_URL.'#local-business', $twice['@graph'][2]['@id']);

        $this->assertSame($graph, $this->projector->attach($graph, [], 'https://jiakeyuan.test/'));
    }

    public function test_attach_also_backfills_a_type_only_organization_node(): void
    {
        $node = $this->projector->node('store', $this->storeProfile(), self::ENTITY_URL);
        $graph = ['@graph' => [['@type' => 'Organization', 'name' => '加客源']]];
        $attached = $this->projector->attach($graph, [$node], 'https://jiakeyuan.test/');

        $this->assertSame([['@id' => self::ENTITY_URL.'#local-business']], $attached['@graph'][0]['location']);
    }

    public function test_summary_lines_and_page_wording_come_from_the_same_projection(): void
    {
        $lines = $this->projector->summaryLines('store', $this->storeProfile(['coverage.areas' => ['北京', '天津']]));

        $this->assertSame('实体门店：朝阳大悦城店', $lines[0]);
        $this->assertContains('地址：北京市 朝阳路 8 号 1 层 101', $lines);
        $this->assertContains('电话：01088886666', $lines);
        $this->assertContains('营业时间：周一-周二 09:00-21:00', $lines);
        $this->assertContains('服务范围：北京、天津', $lines);

        $factory = $this->projector->summaryLines('factory', $this->storeProfile(['offer.capacity' => '月产 12 万件']));
        $this->assertContains('产能规模：月产 12 万件', $factory);
        $this->assertStringStartsWith('工厂/基地：', $factory[0]);
    }

    public function test_the_readable_address_keeps_one_copy_per_administrative_level(): void
    {
        $this->assertSame(
            '北京市 朝阳路 8 号 1 层 101',
            $this->projector->addressText($this->storeProfile()),
            '「北京市」与「北京」同属一级，重复输出只会让 NAP 文本变脏'
        );
        $this->assertSame(
            '河北省 石家庄 朝阳路 8 号',
            $this->projector->addressText($this->storeProfile([
                'location.region' => '河北省',
                'location.locality' => '石家庄',
                'location.street' => '朝阳路 8 号',
            ]))
        );
        $this->assertSame(
            '内蒙古自治区 呼和浩特 工业园 A 区',
            $this->projector->addressText($this->storeProfile([
                'location.region' => '内蒙古自治区',
                'location.locality' => '呼和浩特',
                'location.street' => '工业园 A 区',
            ])),
            '门牌里的「A 区」不是行政归属，不能被去重吃掉'
        );
        $this->assertSame(
            '北京市 朝阳路 8 号 1 层 101',
            $this->projector->addressText($this->storeProfile(['location.locality' => '北京 市'])),
            '运营手打的「北京 市」与「北京市」是同一个归属'
        );
    }

    public function test_hours_text_collapses_full_weeks_and_reuses_the_projection(): void
    {
        $everyday = $this->projector->hoursText($this->storeProfile([
            'hours.spec' => [[
                'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
                'opens' => '09:00', 'closes' => '21:00',
            ]],
        ]));
        $this->assertSame(['营业时间：每天 09:00-21:00'], $everyday);

        $split = $this->projector->hoursText($this->storeProfile([
            'hours.spec' => [
                ['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '21:00'],
                ['days' => ['friday'], 'opens' => '09:00', 'closes' => '21:00'],
            ],
        ]));
        $this->assertSame(['营业时间：周一-周二、周五 09:00-21:00'], $split);
    }

    public function test_phone_and_city_helpers_share_the_profile_order(): void
    {
        $profile = $this->storeProfile(['contact.phones' => ['01088886666', '13800138000'], 'coverage.areas' => ['天津']]);

        $this->assertSame('01088886666', $this->projector->primaryPhone($profile));
        $this->assertSame(['01088886666', '13800138000'], $this->projector->allPhones($profile));
        $this->assertSame(['北京', '天津'], $this->projector->cities($profile));
        $this->assertNull($this->projector->primaryPhone([]));
        $this->assertSame('', $this->projector->addressText([]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, array<string, mixed>>
     */
    private function storeProfile(array $overrides = []): array
    {
        $facets = [
            'identity.name' => '朝阳大悦城店',
            'identity.brand_name' => '加客源',
            'identity.schema_types' => ['Retail'],
            'identity.founded_on' => '2018-06',
            'location.street' => '朝阳路 8 号 1 层 101',
            'location.locality' => '北京',
            'location.region' => '北京市',
            'location.country' => 'CN',
            'location.latitude' => '39.90843',
            'location.longitude' => '116.45785',
            'hours.spec' => [['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '21:00']],
            'contact.phones' => ['01088886666'],
            'contact.email' => 'store@example.test',
            'offer.price_range' => '人均 80 元',
            'offer.payment' => ['现金', '微信'],
            'offer.employees' => '26',
            'media.images' => ['https://cdn.test/store.jpg'],
            'platforms.map_url' => 'https://amap.test/poi/1',
        ];
        foreach ($overrides as $key => $value) {
            $facets[$key] = $value;
        }

        $profile = [];
        foreach ($facets as $key => $value) {
            if ($value === null) {
                continue;
            }
            $profile[explode('.', $key)[0]][$key] = $value;
        }

        return $profile;
    }
}
