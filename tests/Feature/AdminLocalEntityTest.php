<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LocalEntity;
use App\Models\LocalEntityConfirmation;
use App\Models\LocalEntityRevision;
use App\Support\AdminUiRegistry;
use App\Support\LocalEntity\LocalEntityContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminLocalEntityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_reach_the_entity_admin(): void
    {
        $this->get(route('admin.local-entities.index'))->assertRedirect();
        $this->get(route('admin.local-entities.create'))->assertRedirect();

        $this->assertGuest('admin');
    }

    public function test_index_lists_entities_with_quality_and_audit_columns(): void
    {
        $admin = $this->admin();
        $this->entity($admin, ['name' => '朝阳大悦城店', 'slug' => 'chaoyang-store', 'status' => 'published']);
        $this->entity($admin, ['name' => '望京工厂', 'slug' => 'wangjing-factory', 'kind' => 'factory', 'status' => 'draft']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.index'))
            ->assertOk()
            ->assertSee('朝阳大悦城店')
            ->assertSee('望京工厂')
            ->assertSee('/chaoyang-store')
            ->assertSee('/100');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.index', ['kind' => 'factory']))
            ->assertOk()
            ->assertSee('望京工厂')
            ->assertDontSee('朝阳大悦城店');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.index', ['search' => '大悦城', 'status' => 'published']))
            ->assertOk()
            ->assertSee('朝阳大悦城店')
            ->assertDontSee('望京工厂');
    }

    public function test_store_persists_only_declared_facets_and_audits_the_new_draft(): void
    {
        Carbon::setTestNow('2026-12-18 09:00:00');
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.store'), $this->form([
            'slug' => 'chaoyang-store',
            'f_identity_name' => "朝阳 大悦城店",
            'f_identity_alternate_name' => '朝阳店',
            'aggregate_rating' => '4.9',
            'f_location_latitude' => '39.90843',
            'f_location_longitude' => '116.45785',
            'f_offer_certifications' => "ISO9001\n3C 认证",
            'f_hours_by_appointment' => '1',
        ]))->assertRedirect(route('admin.local-entities.show', ['entityId' => 1]));

        $entity = LocalEntity::query()->firstOrFail();
        $this->assertSame('朝阳 大悦城店', $entity->name);
        $this->assertSame('chaoyang-store', $entity->slug);
        $this->assertSame('draft', $entity->status);
        $this->assertTrue($entity->is_primary, '首个实体即主实体');
        $this->assertSame($admin->id, $entity->created_by_admin_id);

        $draft = $entity->draftProfile();
        $this->assertSame('朝阳 大悦城店', $draft['identity']['identity.name']);
        $this->assertSame(['ISO9001', '3C 认证'], $draft['offer']['offer.certifications']);
        $this->assertTrue($draft['hours']['hours.by_appointment']);
        $this->assertSame('39.90843', $draft['location']['location.latitude']);
        $this->assertArrayNotHasKey('aggregate_rating', $draft['identity'], '闭集契约：未声明的字段不得落库');
        $groups = array_keys($draft);
        sort($groups);
        $this->assertSame(['contact', 'coverage', 'hours', 'identity', 'location', 'offer', 'platforms'], $groups);
        $this->assertNull($entity->published_hash, '新建只是草稿，不得伪造线上快照');

        $audit = (array) $entity->last_audit_json;
        $this->assertContains('LE-01', array_column($audit['findings'] ?? [], 'code'));
        $this->assertNotEmpty($audit['audited_at']);
    }

    public function test_store_rejects_invalid_facet_values_without_touching_the_table(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.store'), $this->form([
            'f_identity_founded_on' => '开业于很多年前',
            'f_contact_phones' => '待补充',
        ]))->assertSessionHasErrors(['f_identity_founded_on', 'f_contact_phones']);

        $this->assertSame(0, LocalEntity::query()->count());

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.store'), $this->form([
            'kind' => 'warehouse',
        ]))->assertSessionHasErrors('kind');

        $this->assertSame(0, LocalEntity::query()->count());
    }

    public function test_slug_collides_are_resolved_inside_the_same_site_only(): void
    {
        $admin = $this->admin();
        $first = $this->entity($admin, ['slug' => 'chaoyang-store']);

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.store'), $this->form([
            'slug' => 'chaoyang-store',
        ]))->assertSessionHasErrors('slug');

        $second = $this->entity($admin, ['name' => '朝阳大悦城店', 'slug' => '', 'site_id' => 99]);
        $this->assertNotSame($first->slug, $second->slug);
        $this->assertSame(99, (int) $second->site_id);
        $this->assertTrue((bool) $second->is_primary, '每个站点各有一个主实体');
        $this->assertTrue((bool) $first->refresh()->is_primary, '托管站点的新实体不会抢走主站的主实体');
    }

    public function test_publish_gate_refuses_a_draft_without_the_required_facts(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, [
            'name' => '朝阳大悦城店',
            'publish' => false,
            'draft' => [
                'identity' => ['identity.name' => '朝阳大悦城店'],
                'location' => [
                    'location.street' => '朝阳路 8 号',
                    'location.locality' => '北京',
                    'location.country' => 'CN',
                ],
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.publish', ['entityId' => $entity->id]))
            ->assertSessionHasErrors(['hours.spec', 'contact.phones']);

        $this->assertSame('draft', $entity->refresh()->status);
        $this->assertSame(0, LocalEntityRevision::query()->count());
        $this->assertNull($entity->published_hash);
    }

    public function test_publish_freezes_a_snapshot_and_repeating_it_adds_no_empty_version(): void
    {
        Carbon::setTestNow('2026-12-18 09:00:00');
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => false]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.publish', ['entityId' => $entity->id]))
            ->assertRedirect(route('admin.local-entities.show', ['entityId' => $entity->id]));

        $entity->refresh();
        $this->assertSame('published', $entity->status);
        $this->assertTrue($entity->isPublished());
        $this->assertFalse($entity->hasUnpublishedChanges());
        $this->assertNotNull($entity->published_at);

        $revision = LocalEntityRevision::query()->sole();
        $this->assertSame(1, $revision->version);
        $this->assertSame($entity->published_hash, $revision->snapshot_hash);
        $this->assertSame($entity->published_json, $revision->snapshot_json);
        $this->assertSame($entity->published_revision_id, $revision->id);
        $this->assertSame([], $revision->quality_json['missing_required'], '过了发布闸就不该再记必填缺失');
        $this->assertGreaterThan(50, (int) $revision->quality_json['completeness']);

        // 连点发布不再灌入空版本
        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.publish', ['entityId' => $entity->id]))
            ->assertRedirect();
        $this->assertSame(1, LocalEntityRevision::query()->count());
        $this->assertSame(1, (int) LocalEntityRevision::query()->max('version'));
    }

    public function test_editing_after_publish_marks_drift_until_the_next_publish(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $entity->load('confirmations');
        $this->assertFalse($entity->hasUnpublishedChanges());

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.update', ['entityId' => $entity->id]), $this->form([
            'f_contact_phones' => ['13800138000'],
        ]))->assertRedirect(route('admin.local-entities.show', ['entityId' => $entity->id]));

        $entity->refresh();
        $this->assertTrue($entity->hasUnpublishedChanges());
        $this->assertSame(['13800138000'], $entity->draftProfile()['contact']['contact.phones']);
        $this->assertSame('01088886666', $entity->publishedProfile()['contact']['contact.phones'][0]);

        $codes = array_column((array) (($entity->last_audit_json['findings'] ?? [])), 'code');
        $this->assertContains('LE-02', $codes, '改动未发布必须立刻出现在对账里');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.publish', ['entityId' => $entity->id]))
            ->assertRedirect();
        $entity->refresh();
        $this->assertFalse($entity->hasUnpublishedChanges());
        $this->assertSame(2, LocalEntityRevision::query()->count());
    }

    public function test_confirmations_upsert_one_record_per_group(): void
    {
        Carbon::setTestNow('2026-12-18 09:00:00');
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => false]);

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.confirmations', [
            'entityId' => $entity->id, 'group' => 'contact',
        ]), [
            'source_type' => 'phone_call',
            'source_ref' => '2026-12-18 与店长通话',
            'note' => '门店直线已换成座机',
        ])->assertRedirect(route('admin.local-entities.show', ['entityId' => $entity->id]));

        $record = LocalEntityConfirmation::query()->sole();
        $this->assertSame('contact', $record->group_key);
        $this->assertSame('phone_call', $record->source_type);
        $this->assertSame($admin->id, $record->confirmed_by_admin_id);
        $this->assertFalse($record->isStale());
        $this->assertSame('2027-03-18', $record->expiresAt()->toDateString());

        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.confirmations', [
            'entityId' => $entity->id, 'group' => 'contact',
        ]), ['source_type' => 'platform'])->assertRedirect();

        $this->assertSame(1, LocalEntityConfirmation::query()->count());
        $updated = LocalEntityConfirmation::query()->sole();
        $this->assertSame('platform', $updated->source_type);
        $this->assertNull($updated->source_ref, '再次登记时留空不应保留旧引用');
        $this->assertSame('2026-12-20 09:00:00', $updated->confirmed_at->toDateTimeString());

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.confirmations', [
            'entityId' => $entity->id, 'group' => 'hours',
        ]), ['source_type' => 'weixin'])->assertSessionHasErrors('source_type');
        $this->assertSame(1, LocalEntityConfirmation::query()->count(), '来源不在白名单内不得落库');

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.confirmations', [
            'entityId' => $entity->id, 'group' => 'nonsense',
        ]), ['source_type' => 'storefront'])->assertSessionHasErrors('group');
        $this->assertSame(1, LocalEntityConfirmation::query()->count());

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.confirmations', [
            'entityId' => $entity->id, 'group' => 'hours',
        ]), ['source_type' => 'storefront'])->assertRedirect();
        $this->assertSame(['contact', 'hours'], LocalEntityConfirmation::query()->orderBy('group_key')->pluck('group_key')->all());
    }

    public function test_expired_confirmations_show_up_in_the_audit(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $confirmation = LocalEntityConfirmation::query()->where('entity_id', $entity->id)->where('group_key', 'contact')->firstOrFail();
        $confirmation->forceFill(['confirmed_at' => Carbon::parse('2026-01-01 10:00:00')])->save();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.audit', ['entityId' => $entity->id]))
            ->assertRedirect();

        $audit = (array) $entity->refresh()->last_audit_json;
        $this->assertContains('LE-05', array_column($audit['findings'], 'code'));
        $this->assertLessThan(100, (int) $audit['score']);
        $this->assertSame(LocalEntity::query()->count(), $audit['scanned']['siblings'] + 1);
    }

    public function test_rollback_re_publishes_an_old_snapshot_as_a_new_version(): void
    {
        Carbon::setTestNow('2026-12-18 09:00:00');
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $first = LocalEntityRevision::query()->sole();

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.update', ['entityId' => $entity->id]), $this->form([
            'f_location_street' => '建国路 88 号 3 号楼',
        ]));
        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.publish', ['entityId' => $entity->id]));
        $second = LocalEntityRevision::query()->orderByDesc('version')->firstOrFail();
        $this->assertSame(2, $second->version);

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.rollback', ['entityId' => $entity->id]), [
            'revision_id' => $first->id,
        ])->assertRedirect(route('admin.local-entities.show', ['entityId' => $entity->id]));

        $entity->refresh();
        $third = LocalEntityRevision::query()->orderByDesc('version')->firstOrFail();
        $this->assertSame(3, $third->version);
        $this->assertSame($first->snapshot_hash, $third->snapshot_hash);
        $this->assertSame($first->snapshot_json, $entity->published_json);
        $this->assertSame($third->id, (int) $entity->published_revision_id);
        $this->assertSame('朝阳路 8 号 1 层 101', $entity->publishedProfile()['location']['location.street']);
        $this->assertSame('朝阳路 8 号 1 层 101', $entity->draftProfile()['location']['location.street'], '回滚必须连草稿一起撤回，否则下次发布会把刚撤回的错误值再推上线');
        $this->assertFalse($entity->hasUnpublishedChanges());

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.rollback', ['entityId' => $entity->id]), [
            'revision_id' => $second->id + 10000,
        ])->assertNotFound();
    }

    public function test_detail_page_shows_the_projection_and_the_public_url_of_its_own_site(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $channel = \App\Models\DistributionChannel::query()->create([
            'name' => '托管 GEO 站', 'domain' => 'hosted.example.test', 'endpoint_url' => 'https://hosted.example.test',
            'channel_type' => \App\Models\DistributionChannel::TYPE_HOSTED_SITE, 'status' => \App\Models\DistributionChannel::STATUS_ACTIVE,
        ]);
        $profile = \App\Models\HostedSiteProfile::query()->create([
            'distribution_channel_id' => $channel->id, 'hostname' => 'hosted.example.test', 'root_domain' => 'example.test',
            'serving_status' => \App\Models\HostedSiteProfile::SERVING_ONLINE,
        ]);
        $hosted = $this->entity($admin, ['publish' => true, 'site_id' => (int) $profile->id, 'slug' => 'hosted-store']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.show', ['entityId' => $entity->id]))
            ->assertOk()
            ->assertSee('朝阳大悦城店')
            ->assertSee('01088886666')
            ->assertSee('LocalBusiness')
            ->assertSee('openingHoursSpecification')
            ->assertSee('/locations/chaoyang-store')
            ->assertDontSee('aggregateRating');

        // 托管站的规范链接必须落在自己的域名上，否则后台会指向主站的不存在页面。
        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.show', ['entityId' => $hosted->id]))
            ->assertOk()
            ->assertSee('https://hosted.example.test/locations/hosted-store', false)
            ->assertDontSee(parse_url((string) config('app.url'), PHP_URL_HOST).'/locations/hosted-store', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.edit', ['entityId' => $entity->id]))
            ->assertOk()
            ->assertSee('朝阳路 8 号 1 层 101')
            ->assertSee('f_identity_name', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.local-entities.show', ['entityId' => 424242]))
            ->assertNotFound();
    }

    public function test_archiving_withdraws_the_profile_and_keeps_every_evidence_row(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $entity->forceFill(['is_primary' => true])->save();
        $revisions = LocalEntityRevision::query()->where('entity_id', $entity->id)->count();
        $confirmations = LocalEntityConfirmation::query()->where('entity_id', $entity->id)->count();
        $this->assertGreaterThan(0, $confirmations, '样本本身没有核实记录，这条闸形同虚设');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.archive', ['entityId' => $entity->id]))
            ->assertRedirect(route('admin.local-entities.show', ['entityId' => $entity->id]));

        $fresh = $entity->fresh();
        $this->assertSame('archived', $fresh->status);
        $this->assertFalse((bool) $fresh->is_primary, '归档后还占着主店标记');
        // 归档是可逆下架：版本与人工核实记录必须原样留下，否则复核时无据可查。
        $this->assertSame($revisions, LocalEntityRevision::query()->where('entity_id', $entity->id)->count());
        $this->assertSame($confirmations, LocalEntityConfirmation::query()->where('entity_id', $entity->id)->count());
    }

    public function test_the_detail_page_offers_archive_before_delete_only_once_archived(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        // 状态条里也有「已归档」，按钮文案会互相子串命中；断言只认动作 URL。
        $archiveUrl = route('admin.local-entities.archive', ['entityId' => $entity->id]);
        $deleteUrl = route('admin.local-entities.delete', ['entityId' => $entity->id]);

        $this->actingAs($admin, 'admin')->get(route('admin.local-entities.show', ['entityId' => $entity->id]))
            ->assertOk()
            ->assertSee($archiveUrl)
            ->assertDontSee($deleteUrl, false);

        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.archive', ['entityId' => $entity->id]));

        $this->actingAs($admin, 'admin')->get(route('admin.local-entities.show', ['entityId' => $entity->id]))
            ->assertOk()
            ->assertSee($deleteUrl)
            ->assertDontSee($archiveUrl, false);
    }

    public function test_delete_refuses_a_profile_that_was_never_archived(): void
    {
        $admin = $this->admin();
        $published = $this->entity($admin, ['slug' => 'live-store', 'publish' => true]);
        $draft = $this->entity($admin, ['slug' => 'draft-store']);
        // 拦截要挡住的是「有证据可毁」的样本，否则计数不变可能是本来就没有行。
        $this->assertGreaterThan(0, LocalEntityRevision::query()->where('entity_id', $published->id)->count());

        foreach ([$published, $draft] as $entity) {
            $revisions = LocalEntityRevision::query()->where('entity_id', $entity->id)->count();
            $confirmations = LocalEntityConfirmation::query()->where('entity_id', $entity->id)->count();

            $this->actingAs($admin, 'admin')
                ->post(route('admin.local-entities.delete', ['entityId' => $entity->id]))
                ->assertRedirect()
                ->assertSessionHasErrors([
                    'status' => __('admin.local_entities.delete_requires_archive'),
                ]);

            $this->assertDatabaseHas('local_entities', ['id' => $entity->id]);
            $this->assertSame($revisions, LocalEntityRevision::query()->where('entity_id', $entity->id)->count());
            $this->assertSame($confirmations, LocalEntityConfirmation::query()->where('entity_id', $entity->id)->count());
        }
    }

    public function test_delete_removes_the_entity_with_its_history(): void
    {
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);
        $this->actingAs($admin, 'admin')->post(route('admin.local-entities.archive', ['entityId' => $entity->id]));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.local-entities.delete', ['entityId' => $entity->id]))
            ->assertRedirect(route('admin.local-entities.index'));

        $this->assertDatabaseMissing('local_entities', ['id' => $entity->id]);
        $this->assertSame(0, LocalEntityRevision::query()->count());
        $this->assertSame(0, LocalEntityConfirmation::query()->count());
    }

    public function test_the_entity_pages_render_inside_the_v3_shell_without_leaking_template_source(): void
    {
        config()->set('geoflow.admin_ui_v3_enabled', true);
        $admin = $this->admin();
        $entity = $this->entity($admin, ['publish' => true]);

        $pages = [
            'admin.local-entities.index' => [],
            'admin.local-entities.create' => [],
            'admin.local-entities.show' => ['entityId' => $entity->id],
            'admin.local-entities.edit' => ['entityId' => $entity->id],
        ];

        foreach ($pages as $route => $params) {
            $html = $this->actingAs($admin, 'admin')->get(route($route, $params))->assertOk()->getContent();

            $this->assertStringContainsString('gf-shell__body', $html, $route.' 未进入 V3 外壳');
            $this->assertStringContainsString('data-gf-topbar-identity', $html, $route.' 缺少页头身份');
            foreach (['@foreach', '@endphp', '@php(', '@endif', '<?php'] as $leak) {
                $this->assertStringNotContainsString($leak, $html, $route.' 把未编译的模板吐给了浏览器：'.$leak);
            }
        }

        // 动线按模块归并：四个实体页共用同一条「本地实体」入口，重复访问只刷新位置而不堆叠。
        $entries = (array) session(AdminUiRegistry::RECENT_SESSION_KEY.'.'.$admin->id);
        $this->assertCount(1, $entries, '实体后台要进入「最近访问」动线');
        $this->assertSame('admin.local-entities.index', $entries[0]['route']);
        $this->assertSame('admin.nav.local_entities', $entries[0]['label_key']);
        $this->assertSame('green', $entries[0]['tone']);
        $this->assertNotEmpty($entries[0]['visited_at']);
        // 会话里只存模块定位，不存带参数的 URL：详情页主键不进「最近访问」。
        $this->assertSame(['route', 'label_key', 'tone', 'visited_at'], array_keys($entries[0]));

        $recent = app(AdminUiRegistry::class)->recent($admin);
        $this->assertSame(__('admin.nav.local_entities'), $recent[0]['label']);
        $this->assertNotSame('admin.nav.local_entities', $recent[0]['label'], '「最近访问」的文案必须有语言包');
        $this->assertSame('admin.local-entities.index', $recent[0]['route']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        $fields = [
            'kind' => 'store',
            'slug' => '',
            'f_identity_name' => '朝阳大悦城店',
            'f_location_street' => '朝阳路 8 号 1 层 101',
            'f_location_locality' => '北京',
            'f_location_region' => '北京市',
            'f_location_country' => 'CN',
            'f_hours_spec' => [['days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'], 'opens' => '09:00', 'closes' => '21:00']],
            'f_contact_phones' => ['010-8888 6666'],
            'f_coverage_areas' => '北京、天津',
            'f_platforms_same_as' => "https://www.dianping.com/shop/123\nhttps://jiakeyuan.test/locations/other",
        ];

        return array_replace($fields, $overrides);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function entity(Admin $admin, array $attributes = []): LocalEntity
    {
        $meta = array_intersect_key($attributes, array_flip(['kind', 'slug', 'site_id', 'publish', 'draft', 'status', 'name']));
        $form = $this->form(array_diff_key($attributes, $meta));
        if (($meta['name'] ?? '') !== '') {
            $form['f_identity_name'] = (string) $meta['name'];
        }

        $service = app(\App\Services\LocalEntity\LocalEntityService::class);
        $entity = $service->create($this->facets($form) + [
            'kind' => $meta['kind'] ?? 'store',
            'slug' => $meta['slug'] ?? 'chaoyang-store',
            'site_id' => $meta['site_id'] ?? 0,
        ], $admin, (int) ($meta['site_id'] ?? 0));

        if (! empty($meta['draft'])) {
            $entity->forceFill(['draft_json' => $meta['draft']])->save();
        }
        if (($meta['publish'] ?? false) === true) {
            $service->publish($entity, $admin);
            foreach (array_keys((array) $entity->published_json) as $group) {
                $service->recordConfirmation($entity, $group, ['source_type' => 'storefront'], $admin);
            }
        }
        if (($meta['status'] ?? '') === 'published') {
            $entity->forceFill([
                'status' => 'published',
                'published_json' => $entity->draft_json,
                'published_hash' => LocalEntity::profileHash((array) $entity->draft_json),
                'published_at' => now(),
            ])->save();
        }
        app(\App\Services\LocalEntity\EntityAuditRunner::class)->run($entity->refresh(), 'https://example.test/');

        return $entity->refresh();
    }

    /**
     * 后台表单用 f_* 字段名，服务层用分面点键；这里复刻控制器的映射，避免测试绕过真实入口约定。
     *
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function facets(array $form): array
    {
        $out = [];
        foreach (array_keys(LocalEntityContract::facets()) as $key) {
            $field = 'f_'.str_replace('.', '_', $key);
            if (array_key_exists($field, $form)) {
                $out[$key] = $form[$field];
            }
        }

        return $out;
    }

    private function admin(array $attributes = []): Admin
    {
        return Admin::query()->create([
            'username' => 'le-'.Str::random(8),
            'password' => 'safe-password-123',
            'email' => 'le-'.Str::random(6).'@example.test',
            'display_name' => '实体管理员',
            'role' => 'super_admin',
            'status' => 'active',
            ...$attributes,
        ]);
    }
}
