<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LocalEntity\LocalEntityContract;
use PHPUnit\Framework\TestCase;

class LocalEntityContractTest extends TestCase
{
    private const TEXT_TYPES = ['text', 'paragraph', 'date', 'lat', 'lng', 'int', 'phone', 'phones', 'email', 'url', 'urls', 'areas', 'text_list', 'schema_types', 'hours', 'bool'];

    public function test_facet_inventory_is_a_closed_world_of_known_groups_and_kinds(): void
    {
        $facets = LocalEntityContract::facets();
        $this->assertNotEmpty($facets);

        foreach ($facets as $key => $facet) {
            $this->assertArrayHasKey($facet['group'], LocalEntityContract::GROUPS, $key);
            $this->assertContains($facet['type'], self::TEXT_TYPES, $key);
            $this->assertNotSame('', $facet['label_zh'], $key);
            $this->assertNotSame('', $facet['label_en'], $key);
            foreach (['required', 'recommended'] as $list) {
                foreach ($facet[$list] as $kind) {
                    $this->assertTrue(LocalEntityContract::isKind($kind), $key.'.'.$kind);
                }
            }
        }

        $grouped = LocalEntityContract::grouped();
        $this->assertSame(count($facets), array_sum(array_map('count', $grouped)));
        $this->assertEqualsCanonicalizing(array_keys(LocalEntityContract::GROUPS), array_keys($grouped));
    }

    public function test_required_facets_differ_per_kind(): void
    {
        $store = LocalEntityContract::requiredFor(LocalEntityContract::KIND_STORE);
        $this->assertSame([
            'identity.name', 'location.street', 'location.locality', 'location.country', 'hours.spec', 'contact.phones',
        ], $store);

        // 工厂没有对外营业时间，服务网点必须声明覆盖区域。
        $this->assertNotContains('hours.spec', LocalEntityContract::requiredFor(LocalEntityContract::KIND_FACTORY));
        $this->assertContains('coverage.areas', LocalEntityContract::requiredFor(LocalEntityContract::KIND_SERVICE_CENTER));

        $recommended = LocalEntityContract::recommendedFor(LocalEntityContract::KIND_STORE);
        $this->assertContains('platforms.same_as', $recommended);
        $this->assertNotContains('identity.name', $recommended, '必填项不再重复出现在推荐清单');
    }

    public function test_facets_only_drops_undeclared_keys(): void
    {
        $this->assertSame(
            ['identity.name' => '朝阳门店', 'hours.spec' => []],
            LocalEntityContract::facetsOnly(['identity.name' => '朝阳门店', 'aggregate_rating' => 4.9, 'hours.spec' => []])
        );
    }

    public function test_normalize_keeps_valid_facets_and_reports_the_offenders(): void
    {
        $result = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => " 朝阳 ",
            'unknown.field' => 'x',
            'identity.founded_on' => '2020-02-30',
            'contact.phones' => '010-8888 6666、13800138000',
            'offer.payment' => "现金\n微信, 支付宝",
            'identity.schema_types' => ['Retail', 'Bogus'],
            'hours.by_appointment' => '1',
            'hours.note' => '',
        ]);

        $this->assertSame('朝阳', $result['profile']['identity']['identity.name']);
        $this->assertSame(['01088886666', '13800138000'], $result['profile']['contact']['contact.phones']);
        $this->assertSame(['现金', '微信', '支付宝'], $result['profile']['offer']['offer.payment']);
        $this->assertSame(['Retail'], $result['profile']['identity']['identity.schema_types']);
        $this->assertTrue($result['profile']['hours']['hours.by_appointment']);
        $this->assertArrayNotHasKey('hours.note', $result['profile']['hours']);

        $this->assertSame('local_entity_field_unknown', $result['errors']['unknown.field']);
        $this->assertSame('local_entity_field_invalid', $result['errors']['identity.founded_on']);
        $this->assertArrayNotHasKey('hours.note', $result['errors'], '主动留空的可选字段不该报错');
    }

    public function test_normalize_requires_a_name(): void
    {
        $result = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, ['location.street' => '朝阳路 1 号']);
        $this->assertSame('local_entity_name_required', $result['errors']['identity.name']);
    }

    public function test_normalize_drops_unpaired_coordinates(): void
    {
        $latOnly = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => '门店', 'location.latitude' => '39.9',
        ]);
        $this->assertSame(['local_entity_geo_incomplete'], $latOnly['warnings']);
        $this->assertArrayNotHasKey('location.latitude', $latOnly['profile']['location']);

        $both = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => '门店', 'location.latitude' => '39.9', 'location.longitude' => '116.4',
        ]);
        $this->assertSame([], $both['warnings']);
        $this->assertSame('116.4', $both['profile']['location']['location.longitude']);
    }

    public function test_nationwide_without_areas_is_a_warning_not_an_error(): void
    {
        $bare = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => '门店', 'coverage.nationwide' => '1',
        ]);
        $this->assertSame(['local_entity_nationwide_without_areas'], $bare['warnings']);

        $withAreas = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => '门店', 'coverage.nationwide' => '1', 'coverage.areas' => '北京、天津',
        ]);
        $this->assertSame([], $withAreas['warnings']);
        $this->assertSame(['北京', '天津'], $withAreas['profile']['coverage']['coverage.areas']);
    }

    public function test_normalize_propagates_opening_hours_errors(): void
    {
        $result = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'identity.name' => '门店',
            'hours.spec' => [['days' => ['friday'], 'opens' => '20:00', 'closes' => '02:00']],
        ]);
        $this->assertSame('local_entity_hours_overnight', $result['errors']['hours.spec']);
        $this->assertArrayNotHasKey('hours.spec', $result['profile']['hours'] ?? []);
    }

    public function test_normalize_sorts_groups_and_facet_keys_for_stable_hashes(): void
    {
        $first = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'contact.phones' => ['13800138000'], 'identity.name' => '门店', 'location.street' => '朝阳路 1 号',
        ]);
        $second = LocalEntityContract::normalize(LocalEntityContract::KIND_STORE, [
            'location.street' => '朝阳路 1 号', 'identity.name' => '门店', 'contact.phones' => ['13800138000'],
        ]);

        $this->assertSame($first['profile'], $second['profile']);
        $this->assertSame(array_keys($first['profile']), ['contact', 'identity', 'location']);
    }

    public function test_completeness_weights_required_over_recommended(): void
    {
        $empty = LocalEntityContract::completeness(LocalEntityContract::KIND_STORE, []);
        $this->assertSame(LocalEntityContract::requiredFor(LocalEntityContract::KIND_STORE), $empty['missing_required']);
        $this->assertSame(0, $empty['score']);

        $requiredOnly = LocalEntityContract::completeness(LocalEntityContract::KIND_STORE, $this->profileOf(
            LocalEntityContract::requiredFor(LocalEntityContract::KIND_STORE)
        ));
        $this->assertSame([], $requiredOnly['missing_required']);
        $this->assertGreaterThan(50, $requiredOnly['score']);
        $this->assertLessThan(100, $requiredOnly['score']);

        $full = LocalEntityContract::completeness(LocalEntityContract::KIND_STORE, $this->profileOf(array_keys(LocalEntityContract::facets())));
        $this->assertSame(100, $full['score']);
        $this->assertSame([], $full['missing_recommended']);
    }

    public function test_schema_types_and_kind_labels_localize_by_locale_prefix(): void
    {
        $this->assertSame(['LocalBusiness', 'Store'], LocalEntityContract::defaultSchemaTypes(LocalEntityContract::KIND_STORE));
        $this->assertSame(['Factory'], LocalEntityContract::defaultSchemaTypes(LocalEntityContract::KIND_FACTORY));
        $this->assertSame(['LocalBusiness'], LocalEntityContract::defaultSchemaTypes('unknown'));
        foreach (LocalEntityContract::kinds() as $kind) {
            foreach (LocalEntityContract::defaultSchemaTypes($kind) as $type) {
                $this->assertContains($type, LocalEntityContract::SCHEMA_TYPES, $kind);
            }
        }

        $this->assertSame('实体门店', LocalEntityContract::kindLabel(LocalEntityContract::KIND_STORE, 'zh_CN'));
        $this->assertSame('Store', LocalEntityContract::kindLabel(LocalEntityContract::KIND_STORE, 'en'));
        $this->assertSame('Factory', LocalEntityContract::kindLabel(LocalEntityContract::KIND_FACTORY, 'ja'));
        $this->assertSame('unknown_kind', LocalEntityContract::kindLabel('unknown_kind', 'zh'));
        $this->assertSame(LocalEntityContract::kinds(), array_keys(LocalEntityContract::kindLabels('en')));

        $facet = LocalEntityContract::facets()['identity.name'];
        $this->assertSame('门店/工厂名称', LocalEntityContract::label($facet, 'zh_CN'));
        $this->assertSame('Business name', LocalEntityContract::label($facet, 'en'));
    }

    public function test_confirmation_ttl_is_stricter_for_fast_drifting_groups(): void
    {
        $this->assertSame(90, LocalEntityContract::confirmTtl('contact'));
        $this->assertSame(90, LocalEntityContract::confirmTtl('hours'));
        $this->assertSame(180, LocalEntityContract::confirmTtl('location'));
        $this->assertSame(365, LocalEntityContract::confirmTtl('identity'));
        $this->assertSame(180, LocalEntityContract::confirmTtl('not_a_group'));
        foreach (array_keys(LocalEntityContract::GROUPS) as $group) {
            $this->assertGreaterThanOrEqual(1, LocalEntityContract::confirmTtl($group));
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array<string, mixed>>
     */
    private function profileOf(array $keys): array
    {
        $profile = [];
        foreach ($keys as $key) {
            $group = LocalEntityContract::facets()[$key]['group'];
            $profile[$group][$key] = 'placeholder';
        }

        return $profile;
    }
}
