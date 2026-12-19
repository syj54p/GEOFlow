<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\LocalEntity;
use App\Models\LocalEntityConfirmation;
use App\Services\LocalEntity\EntityConsistencyAuditor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class EntityConsistencyAuditTest extends TestCase
{
    private const NOW = '2026-12-18 12:00:00';

    private EntityConsistencyAuditor $auditor;

    protected function setUp(): void
    {
        $this->auditor = new EntityConsistencyAuditor();
        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    public function test_a_clean_published_entity_scores_full_marks(): void
    {
        $result = $this->audit(published: $this->profile([
            'location.latitude' => '39.90843', 'location.longitude' => '116.45785',
            'platforms.same_as' => ['https://www.dianping.com/shop/123'],
        ]), context: ['site_url' => 'https://jiakeyuan.test/']);

        $this->assertSame([], array_column($result['findings'], 'code'));
        $this->assertSame(100, $result['score']);
        $this->assertSame('A', $result['grade']);
    }

    public function test_an_unpublished_entity_is_flagged_before_anything_else(): void
    {
        $result = $this->audit(published: [], status: 'draft');

        $this->assertSame(['LE-01'], array_column($result['findings'], 'code'));
        $this->assertSame(78, $result['score'], 'high = 22 分');
        $this->assertSame('B', $result['grade']);

        $finding = $result['findings'][0];
        $this->assertSame('admin.local-entities.publish', $finding['action_route']);
        $this->assertStringContainsString('draft', $finding['detail']);
    }

    public function test_a_draft_that_diverges_from_the_live_snapshot_is_flagged(): void
    {
        $published = $this->profile();
        $draft = $published;
        $draft['contact']['contact.phones'] = ['13800138000'];

        $this->assertContains('LE-02', array_column($this->audit(published: $published, draft: $draft)['findings'], 'code'));
        $this->assertNotContains('LE-02', array_column($this->audit(published: $published, draft: $published)['findings'], 'code'));
        $this->assertNotContains('LE-02', array_column($this->audit(published: $published, draft: [])['findings'], 'code'), '没有草稿可发时不该催促发布');
    }

    public function test_a_published_profile_without_required_facts_fails_the_gate(): void
    {
        $result = $this->audit(published: ['identity' => ['identity.name' => '朝阳店']], draft: []);
        $finding = $this->finding($result, 'LE-03');

        $this->assertNotNull($finding);
        $this->assertSame('high', $finding['level']);
        $this->assertContains('contact.phones', $finding['fields']);
        $this->assertContains('hours.spec', $finding['fields']);
        $this->assertStringContainsString('联系电话', $finding['detail'], '提示要用分面中文名而不是字段键');
        $this->assertSame('admin.local-entities.edit', $finding['action_route']);
    }

    public function test_public_facts_need_a_confirmation_and_it_expires(): void
    {
        $profile = $this->profile();
        $never = $this->audit(published: $profile, draft: [], confirm: []);
        $finding = $this->finding($never, 'LE-04');

        $this->assertNotNull($finding);
        $this->assertContains('contact', $finding['fields']);
        $this->assertSame('confirmations', $finding['anchor']);

        $stale = $this->audit(published: $profile, draft: [], confirm: [
            'contact' => '2026-01-01 10:00:00',
            'identity' => self::NOW, 'location' => self::NOW, 'hours' => self::NOW, 'coverage' => self::NOW,
        ]);
        $staleFinding = $this->finding($stale, 'LE-05');
        $this->assertNotNull($staleFinding, '联系电话 90 天未复核即过期');
        $this->assertSame(['contact'], $staleFinding['fields']);
        $this->assertSame('high', $staleFinding['level']);
        $this->assertStringContainsString('2026-01-01', $staleFinding['detail']);
        $this->assertNull($this->finding($stale, 'LE-04'), '已登记来源的分组不该再算从未核实');

        $fresh = $this->audit(published: $profile, draft: [], confirm: ['contact' => '2026-10-20 10:00:00']);
        $this->assertNull($this->finding($fresh, 'LE-05'), '90 天内算新鲜');
        $this->assertNotContains('contact', $this->finding($fresh, 'LE-04')['fields']);
    }

    public function test_coordinates_are_required_for_near_me_questions(): void
    {
        $this->assertContains('LE-06', array_column($this->audit()['findings'], 'code'));
        $this->assertNotContains('LE-06', array_column($this->audit(published: $this->profile([
            'location.latitude' => '39.90843', 'location.longitude' => '116.45785',
        ]), draft: [])['findings'], 'code'));
    }

    public function test_two_entities_sharing_one_point_with_different_addresses_collide(): void
    {
        $profile = $this->profile(['location.latitude' => '39.90843', 'location.longitude' => '116.45785']);
        $collision = $this->audit(published: $profile, draft: [], context: ['sibling_entities' => [
            ['slug' => 'other', 'name' => '望京店', 'latitude' => '39.90843', 'longitude' => '116.45785', 'street' => '望京街 9 号'],
            'not-an-array',
        ]]);
        $finding = $this->finding($collision, 'LE-07');
        $this->assertNotNull($finding);
        $this->assertStringContainsString('望京店', $finding['detail']);

        $sameAddress = $this->audit(published: $profile, draft: [], context: ['sibling_entities' => [
            ['slug' => 'other', 'name' => '望京店', 'latitude' => '39.90843', 'longitude' => '116.45785', 'street' => '朝阳路 8 号 1 层 101'],
        ]]);
        $this->assertNull($this->finding($sameAddress, 'LE-07'), '同址同点属于重复录入而非坐标冲突');

        $otherPoint = $this->audit(published: $profile, draft: [], context: ['sibling_entities' => [
            ['slug' => 'other', 'name' => '望京店', 'latitude' => '39.99', 'longitude' => '116.47', 'street' => '望京街 9 号'],
        ]]);
        $this->assertNull($this->finding($otherPoint, 'LE-07'));
    }

    public function test_body_copy_must_not_reuse_an_old_phone_or_address(): void
    {
        $result = $this->audit(context: ['articles' => [
            ['label' => '门店开业指南', 'text' => '到店咨询电话：13800138000，地址：建国路 88 号 3 号楼。'],
            ['label' => '空正文', 'text' => '   '],
        ], 'site_url' => 'https://jiakeyuan.test/']);

        $phone = $this->finding($result, 'LE-08');
        $this->assertNotNull($phone);
        $this->assertStringContainsString('13800138000', $phone['detail']);
        $this->assertStringContainsString('门店开业指南', $phone['detail']);
        $this->assertStringContainsString('01088886666', $phone['detail'], '要给出权威值，编辑才知道改成什么');
        $this->assertSame('snapshot', $phone['anchor']);
        $this->assertNotNull($this->finding($result, 'LE-09'));

        $consistent = $this->audit(context: ['articles' => [[
            'label' => '门店开业指南',
            'text' => '权威电话 010-8888 6666 可预约。地址：朝阳路 8 号 1 层 101。价格 1200 元，2024 年开业。',
        ]], 'site_url' => 'https://jiakeyuan.test/']);
        $codes = array_column($consistent['findings'], 'code');
        $this->assertNotContains('LE-08', $codes, '带分隔符与省略区号的写法都算同一号码');
        $this->assertNotContains('LE-09', $codes, '正文写街道门牌即可，不该要求整串重复');
    }

    public function test_declared_areas_without_any_local_content_are_a_gap(): void
    {
        $profile = $this->profile(['coverage.areas' => ['北京', '廊坊']]);

        $gap = $this->audit(published: $profile, draft: [], context: ['region_page_counts' => ['北京' => 4, '廊坊' => 0]]);
        $finding = $this->finding($gap, 'LE-10');
        $this->assertNotNull($finding);
        $this->assertStringContainsString('廊坊', $finding['detail']);
        $this->assertStringNotContainsString('北京', $finding['detail'], '所在城市有内容即算覆盖');

        $covered = $this->audit(published: $profile, draft: [], context: ['region_page_counts' => ['北京' => 4, '廊坊' => 2]]);
        $this->assertNull($this->finding($covered, 'LE-10'));

        $this->assertNull($this->finding($this->audit(published: $profile, draft: []), 'LE-10'), '没有区域统计时不猜测缺口');
    }

    public function test_platform_profiles_build_identity_or_are_reported_as_dropped(): void
    {
        $none = $this->audit(draft: []);
        $this->assertNotNull($this->finding($none, 'LE-11'));
        $this->assertSame('low', $this->finding($none, 'LE-11')['level']);

        $healthy = $this->audit(published: $this->profile([
            'platforms.same_as' => ['https://www.dianping.com/shop/123', 'https://ditu.amap.com/place/B0FF'],
        ]), draft: [], context: ['site_url' => 'https://jiakeyuan.test/']);
        $this->assertNull($this->finding($healthy, 'LE-11'));
        $this->assertNull($this->finding($healthy, 'LE-12'));

        $polluted = $this->audit(published: $this->profile([
            'platforms.same_as' => ['https://jiakeyuan.test/locations/a', 'https://github.com/acme/app'],
        ]), draft: [], context: ['site_url' => 'https://jiakeyuan.test/']);
        $this->assertNotNull($this->finding($polluted, 'LE-12'));
        $this->assertStringContainsString('2 条', $this->finding($polluted, 'LE-12')['title']);
    }

    public function test_score_and_grade_follow_the_published_penalty_table(): void
    {
        // 仅有 LE-11（low 6 分）
        $low = $this->audit(published: $this->profile([
            'location.latitude' => '39.90843', 'location.longitude' => '116.45785',
        ]), draft: []);
        $this->assertSame(['LE-11'], array_column($low['findings'], 'code'));
        $this->assertSame(94, $low['score']);
        $this->assertSame('A', $low['grade']);

        // LE-04 medium + LE-06 medium + LE-11 low = 12+12+6
        $mid = $this->audit(draft: [], confirm: []);
        $this->assertSame(['LE-04', 'LE-06', 'LE-11'], array_column($mid['findings'], 'code'));
        $this->assertSame(70, $mid['score']);
        $this->assertSame('C', $mid['grade']);

        // 必填缺失 high + 从未核实 medium + 无坐标 medium + 无平台 low = 48
        $bad = $this->audit(published: ['identity' => ['identity.name' => '朝阳店']], draft: [], confirm: []);
        $this->assertSame(48, $bad['score']);
        $this->assertSame('D', $bad['grade']);
    }

    public function test_findings_only_point_at_actions_the_operator_can_take(): void
    {
        $result = $this->audit(published: $this->profile([
            'platforms.same_as' => ['https://github.com/acme/app'],
        ]), draft: [], confirm: [], context: [
            'articles' => [['label' => 'a', 'text' => '电话：13800138000']],
            'site_url' => 'https://jiakeyuan.test/',
            'region_page_counts' => ['北京' => 0],
            'sibling_entities' => [],
        ]);

        $this->assertNotEmpty($result['findings']);
        foreach ($result['findings'] as $finding) {
            $this->assertContains($finding['action_route'], ['admin.local-entities.publish', 'admin.local-entities.edit', null], $finding['code']);
            $this->assertContains($finding['anchor'], ['', 'snapshot', 'confirmations'], $finding['code']);
            $this->assertContains($finding['level'], ['high', 'medium', 'low'], $finding['code']);
            $this->assertNotSame('', $finding['title'], $finding['code']);
            $this->assertNotSame('', $finding['detail'], $finding['code']);
            $this->assertNotSame('', $finding['action'], $finding['code']);
            $this->assertSame(array_values($finding['fields']), $finding['fields'], $finding['code']);
            $this->assertSame($finding['action_route'] === null || $finding['anchor'] === '', true, $finding['code'].' 只能给一个落点');
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $published
     * @param  array<string, array<string, mixed>>|null  $draft  null 表示与线上一致
     * @param  array<string, string>|null  $confirm  group_key => confirmed_at，null 表示全部分组刚核实
     * @param  array<string, mixed>  $context
     * @return array{score:int, grade:string, findings: list<array<string, mixed>>}
     */
    private function audit(
        array $published = [],
        ?array $draft = null,
        ?array $confirm = null,
        string $status = 'published',
        array $context = []
    ): array {
        $published = $published === [] ? $this->profile() : $published;
        $draft ??= $published;
        $groups = $confirm === null ? array_fill_keys(array_keys($published), self::NOW) : $confirm;
        $confirmations = [];
        foreach ($groups as $group => $confirmedAt) {
            $confirmations[] = $this->confirmation($group, $confirmedAt);
        }

        $entity = new LocalEntity([
            'kind' => 'store',
            'status' => $status,
            'slug' => 'chaoyang-store',
            'published_json' => $published,
            'draft_json' => $draft,
            'published_hash' => LocalEntity::profileHash($published),
        ]);
        if ($status !== 'published') {
            $entity->published_json = null;
            $entity->published_hash = null;
        }
        $entity->setRelation('confirmations', new Collection($confirmations));

        return $this->auditor->audit($entity, $context);
    }

    /**
     * 日期字段走原始属性：Eloquent 的日期写入要问连接的格式，纯单测没有连接解析器。
     */
    private function confirmation(string $group, string $confirmedAt): LocalEntityConfirmation
    {
        $record = new LocalEntityConfirmation();
        $record->setRawAttributes([
            'group_key' => $group,
            'source_type' => 'storefront',
            'confirmed_at' => Carbon::parse($confirmedAt),
        ], true);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, array<string, mixed>>
     */
    private function profile(array $overrides = []): array
    {
        $facets = [
            'identity.name' => '朝阳大悦城店',
            'location.street' => '朝阳路 8 号 1 层 101',
            'location.locality' => '北京',
            'location.region' => '北京市',
            'location.country' => 'CN',
            'hours.spec' => [['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '21:00']],
            'contact.phones' => ['01088886666'],
            'coverage.areas' => ['北京'],
        ];
        foreach ($overrides as $key => $value) {
            $facets[$key] = $value;
        }

        $profile = [];
        foreach ($facets as $key => $value) {
            $profile[explode('.', $key)[0]][$key] = $value;
        }

        return $profile;
    }

    /**
     * @param  array{findings: list<array<string, mixed>>}  $result
     * @return array<string, mixed>|null
     */
    private function finding(array $result, string $code): ?array
    {
        foreach ($result['findings'] as $finding) {
            if ($finding['code'] === $code) {
                return $finding;
            }
        }

        return null;
    }
}
