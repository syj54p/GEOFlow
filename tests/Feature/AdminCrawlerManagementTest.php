<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\CrawlerDailyStat;
use App\Models\CrawlerDailyTopUrl;
use App\Models\CrawlerEventRaw;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use App\Support\AdminUiRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCrawlerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_all_management_pages_and_writes(): void
    {
        foreach ($this->managementRequests() as [$method, $name, $parameters]) {
            $this->call($method, route($name, $parameters))->assertRedirect(route('admin.login'));
        }
        $this->assertDatabaseCount('crawler_servers', 0);
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
    }

    public function test_ordinary_admins_read_lists_but_cannot_open_or_submit_protected_actions(): void
    {
        $server = $this->server();
        $site = $this->site();
        $this->actingAs($this->admin('admin'), 'admin');
        $this->get(route('admin.crawler-monitor.servers.index'))->assertOk()
            ->assertSee($server->name)->assertDontSee(route('admin.crawler-monitor.servers.create'), false)
            ->assertDontSee(route('admin.crawler-monitor.servers.deployment', ['serverId' => $server->id]), false);
        $this->get(route('admin.crawler-monitor.sites.index'))->assertOk()
            ->assertSee($site->primary_domain)->assertDontSee(route('admin.crawler-monitor.sites.create'), false)
            ->assertDontSee(route('admin.crawler-monitor.sites.edit', ['monitoredSiteId' => $site->id]), false);
        foreach ($this->managementRequests() as [$method, $name, $parameters]) {
            if (str_ends_with($name, '.index')) {
                continue;
            }
            $this->call($method, route($name, $parameters), [
                ...$this->serverInput(), ...$this->siteInput(), 'confirm_rotation' => '1', 'confirm_delete' => '1',
            ])->assertForbidden();
        }
        $this->assertDatabaseCount('crawler_servers', 1);
        $this->assertDatabaseCount('crawler_monitored_sites', 1);
        $this->assertSame(hash('sha256', 'original-token'), $server->fresh()->ingest_token_hash);
        $this->assertSame('alpha.test', $site->fresh()->primary_domain);
    }

    public function test_empty_lists_and_create_forms_render_without_telemetry(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->get(route('admin.crawler-monitor.servers.index'))->assertOk()->assertSee('data-crawler-servers-empty', false);
        $this->get(route('admin.crawler-monitor.sites.index'))->assertOk()->assertSee('data-crawler-sites-empty', false);
        $this->get(route('admin.crawler-monitor.servers.create'))->assertOk()->assertSee('name="server_code"', false);
        $this->get(route('admin.crawler-monitor.sites.create'))->assertOk()->assertSee('name="domain_aliases"', false);
    }

    public function test_server_creation_displays_plaintext_once_without_persisting_or_logging_it(): void
    {
        $this->auditTable();
        $this->actingAs($this->admin(), 'admin');
        $response = $this->post(route('admin.crawler-monitor.servers.store'), [
            ...$this->serverInput(), 'server_code' => ' NODE-ONE ', 'extra_payload' => 'gfc_request-secret',
            'ingest_token_hash' => 'attacker-hash', 'total_events_ingested' => 999,
        ])->assertOk()->assertSee('data-crawler-deployment', false);
        $plain = $this->responseToken($response);
        $server = CrawlerServer::query()->sole();
        $this->assertSame('node-one', $server->server_code);
        $this->assertSame(hash('sha256', $plain), $server->ingest_token_hash);
        $this->assertNotSame($plain, $server->ingest_token_hash);
        $this->assertSame(substr($plain, 0, 12), $server->token_prefix);
        $this->assertSame(0, $server->total_events_ingested);
        $this->assertStringNotContainsString($plain, json_encode($server->getAttributes(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($plain, json_encode(session()->all(), JSON_THROW_ON_ERROR));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $log = AdminActivityLog::query()->sole();
        $this->assertSame(['http_status' => '200', 'success' => true], json_decode($log->details, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($plain, $log->toJson());
        $this->assertStringNotContainsString('gfc_request-secret', $log->toJson());
        $this->get(route('admin.crawler-monitor.servers.index'))->assertOk()
            ->assertSee($server->token_prefix.'***')->assertDontSee($plain)->assertDontSee($server->ingest_token_hash);
        $this->get(route('admin.crawler-monitor.servers.deployment', ['serverId' => $server->id]))->assertOk()
            ->assertDontSee($plain)->assertDontSee($server->ingest_token_hash)
            ->assertDontSee('id="crawler-copy-token"', false)
            ->assertSee('&lt;REPLACE_WITH_SERVER_INGEST_TOKEN&gt;', false);
    }

    public function test_locale_switch_returns_to_deployment_after_background_recent_read_without_referrer(): void
    {
        config(['geoflow.admin_ui_v3_enabled' => true]);
        $server = $this->server();
        $this->actingAs($this->admin(), 'admin');
        $deploymentUrl = route('admin.crawler-monitor.servers.deployment', ['serverId' => $server->id]);
        $this->get($deploymentUrl)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->getJson(route('admin.recent.index', ['limit' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();
        $this->assertSame($deploymentUrl, session()->previousUrl());

        $this->get(route('admin.locale.switch', ['locale' => 'pt_BR']))
            ->assertRedirect($deploymentUrl)->assertSessionHas('locale', 'pt_BR');
        $response = $this->get($deploymentUrl)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_rotation_requires_confirmation_and_immediately_revokes_the_old_ingest_token(): void
    {
        $this->auditTable();
        $server = $this->server();
        $this->actingAs($this->admin(), 'admin');
        $url = route('admin.crawler-monitor.servers.rotate', ['serverId' => $server->id]);
        $this->post($url)->assertSessionHasErrors('confirm_rotation');
        $this->assertSame(hash('sha256', 'original-token'), $server->fresh()->ingest_token_hash);
        session()->forget('errors');
        $response = $this->post($url, ['confirm_rotation' => '1'])->assertOk();
        $plain = $this->responseToken($response);
        $this->ingest('original-token')->assertUnauthorized();
        $this->ingest($plain)->assertStatus(202)->assertJsonPath('data.accepted_count', 1);
        $this->assertSame(hash('sha256', $plain), $server->fresh()->ingest_token_hash);
        $this->assertDatabaseCount('crawler_events_raw', 1);
        $this->assertStringNotContainsString($plain, json_encode(session()->all(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($plain, AdminActivityLog::query()->get()->toJson());
        $this->get(route('admin.crawler-monitor.servers.deployment', ['serverId' => $server->id]))->assertOk()->assertDontSee($plain);
    }

    public function test_server_edit_keeps_code_and_credentials_immutable_and_disabling_blocks_ingest(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin(), 'admin');
        $url = route('admin.crawler-monitor.servers.update', ['serverId' => $server->id]);
        $this->patch($url, [...$this->serverInput(), 'status' => 'disabled', 'server_code' => 'hijacked', 'ingest_token_hash' => 'hijacked'])
            ->assertRedirect(route('admin.crawler-monitor.servers.index'));
        $this->assertSame('node-one', $server->fresh()->server_code);
        $this->assertSame(hash('sha256', 'original-token'), $server->fresh()->ingest_token_hash);
        $this->ingest('original-token')->assertForbidden()->assertJsonPath('error.code', 'crawler_server_disabled');
        $this->assertDatabaseCount('crawler_events_raw', 0);
        $this->patch($url, $this->serverInput())->assertRedirect();
        $this->ingest('original-token')->assertStatus(202);
    }

    #[DataProvider('invalidServerInputs')]
    public function test_invalid_server_input_is_rejected_without_creating_credentials(array $override, string $field): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.crawler-monitor.servers.store'), [...$this->serverInput(), ...$override])
            ->assertSessionHasErrors($field);
        $this->assertDatabaseCount('crawler_servers', 0);
    }

    public static function invalidServerInputs(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'invalid code' => [['server_code' => 'bad/code'], 'server_code'],
            'oversized code' => [['server_code' => str_repeat('a', 65)], 'server_code'],
            'unknown environment' => [['environment' => 'other'], 'environment'],
            'unknown status' => [['status' => 'paused'], 'status'],
            'oversized notes' => [['notes' => str_repeat('a', 2001)], 'notes'],
        ];
    }

    public function test_server_code_duplicates_are_rejected_after_case_and_whitespace_normalization(): void
    {
        $this->server();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.crawler-monitor.servers.store'), [...$this->serverInput(), 'server_code' => ' NODE-ONE '])
            ->assertSessionHasErrors('server_code');
        $this->assertDatabaseCount('crawler_servers', 1);
    }

    public function test_site_creation_and_edit_normalize_domains_without_changing_tenant_attribution(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->post(route('admin.crawler-monitor.sites.store'), [
            ...$this->siteInput(), 'primary_domain' => 'HTTPS://ALPHA.TEST:443/path',
            'domain_aliases' => " WWW.ALPHA.TEST:443\r\nwww.alpha.test\nalpha.test\r m.alpha.test ", 'site_id' => 999,
        ])->assertRedirect(route('admin.crawler-monitor.sites.index'));
        $site = CrawlerMonitoredSite::query()->sole();
        $this->assertSame('alpha.test', $site->primary_domain);
        $this->assertSame(['www.alpha.test', 'm.alpha.test'], $site->domain_aliases);
        $this->assertNull($site->site_id);
        $site->update(['site_id' => 123]);
        $this->patch(route('admin.crawler-monitor.sites.update', ['monitoredSiteId' => $site->id]), [
            ...$this->siteInput(), 'domain_aliases' => "www.alpha.test\nm.alpha.test", 'status' => 'paused',
            'strip_query_params' => '0', 'site_id' => 999,
        ])->assertRedirect(route('admin.crawler-monitor.sites.index'));
        $this->assertSame('paused', $site->fresh()->status);
        $this->assertFalse($site->fresh()->strip_query_params);
        $this->assertSame(123, $site->fresh()->site_id);
    }

    #[DataProvider('invalidSiteInputs')]
    public function test_invalid_site_input_is_rejected_without_creating_a_site(array $override, string $field): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.crawler-monitor.sites.store'), [...$this->siteInput(), ...$override])
            ->assertSessionHasErrors($field);
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
    }

    public static function invalidSiteInputs(): array
    {
        return [
            'missing customer' => [['customer_name' => ''], 'customer_name'],
            'IP primary' => [['primary_domain' => '203.0.113.1'], 'primary_domain'],
            'localhost primary' => [['primary_domain' => 'localhost'], 'primary_domain'],
            'invalid primary' => [['primary_domain' => 'bad domain.test'], 'primary_domain'],
            'IP alias' => [['domain_aliases' => '203.0.113.2'], 'domain_aliases'],
            'oversized alias' => [['domain_aliases' => str_repeat('a', 256).'.test'], 'domain_aliases'],
            'too many aliases' => [['domain_aliases' => implode("\n", array_map(fn ($n) => 'a'.$n.'.test', range(1, 33)))], 'domain_aliases'],
            'array aliases' => [['domain_aliases' => ['a.test']], 'domain_aliases'],
            'invalid status' => [['status' => 'disabled'], 'status'],
            'invalid strip' => [['strip_query_params' => 'maybe'], 'strip_query_params'],
        ];
    }

    public function test_domain_conflicts_cover_primary_and_alias_combinations_on_create_and_edit(): void
    {
        $this->site(['domain_aliases' => ['shared.test']]);
        $other = $this->site(['primary_domain' => 'other.test']);
        $this->actingAs($this->admin(), 'admin');
        foreach ([
            ['primary_domain' => 'ALPHA.TEST'], ['primary_domain' => 'SHARED.TEST'],
            ['primary_domain' => 'new.test', 'domain_aliases' => 'alpha.test'],
            ['primary_domain' => 'new.test', 'domain_aliases' => 'shared.test'],
        ] as $override) {
            $this->post(route('admin.crawler-monitor.sites.store'), [...$this->siteInput(), ...$override])
                ->assertSessionHasErrors(['primary_domain' => __('admin.crawler_monitor.domain_conflict')]);
            $this->patch(route('admin.crawler-monitor.sites.update', ['monitoredSiteId' => $other->id]), [...$this->siteInput(), ...$override])
                ->assertSessionHasErrors('primary_domain');
        }
        $this->assertDatabaseCount('crawler_monitored_sites', 2);
        $this->assertSame('other.test', $other->fresh()->primary_domain);
    }

    public function test_deleting_a_site_requires_confirmation_and_preserves_raw_events(): void
    {
        $site = $this->site();
        $server = $this->server();
        $this->ingest('original-token')->assertStatus(202);
        $this->assertDatabaseCount('crawler_daily_stats', 1);
        $this->assertDatabaseCount('crawler_daily_top_urls', 1);
        $this->actingAs($this->admin(), 'admin');
        $url = route('admin.crawler-monitor.sites.destroy', ['monitoredSiteId' => $site->id]);
        $this->delete($url)->assertSessionHasErrors('confirm_delete');
        $this->assertDatabaseCount('crawler_monitored_sites', 1);
        $this->delete($url, ['confirm_delete' => '1'])->assertRedirect(route('admin.crawler-monitor.sites.index'));
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
        $this->assertSame(0, CrawlerDailyStat::query()->count());
        $this->assertSame(0, CrawlerDailyTopUrl::query()->count());
        $raw = CrawlerEventRaw::query()->sole();
        $this->assertNull($raw->monitored_site_id);
        $this->assertFalse($raw->is_unmatched);
        $this->assertSame($server->id, $raw->server_id);
    }

    public function test_missing_and_invalid_identifiers_cannot_reach_management_records(): void
    {
        $this->actingAs($this->admin(), 'admin');
        foreach (['0', '-1', 'abc', '999999', '1234567890123456789'] as $id) {
            $this->get(route('admin.crawler-monitor.servers.edit', ['serverId' => $id]))->assertNotFound();
            $this->get(route('admin.crawler-monitor.servers.deployment', ['serverId' => $id]))->assertNotFound();
            $this->get(route('admin.crawler-monitor.sites.edit', ['monitoredSiteId' => $id]))->assertNotFound();
        }
    }

    public function test_lists_paginate_escape_input_and_do_not_reveal_hashes(): void
    {
        $server = $this->server(['name' => '<script>bad()</script>']);
        $site = $this->site(['customer_name' => '<img src=x onerror=bad()>']);
        foreach (range(2, 26) as $number) {
            $this->server(['server_code' => 'node-'.$number, 'ingest_token_hash' => hash('sha256', 'token-'.$number)]);
            $this->site(['primary_domain' => 'site-'.$number.'.test']);
        }
        $this->actingAs($this->admin(), 'admin');
        $this->get(route('admin.crawler-monitor.servers.index'))->assertOk()
            ->assertViewHas('servers', fn ($rows) => $rows->count() === 25 && $rows->total() === 26)
            ->assertDontSee('data-crawler-server="'.$server->id.'"', false);
        $this->get(route('admin.crawler-monitor.servers.index', ['page' => 2]))->assertOk()
            ->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)->assertDontSee('<script>bad()</script>', false)
            ->assertDontSee($server->ingest_token_hash);
        $this->get(route('admin.crawler-monitor.sites.index', ['page' => 2]))->assertOk()
            ->assertSee('&lt;img src=x onerror=bad()&gt;', false)->assertDontSee('<img src=x onerror=bad()>', false);
        $this->get(route('admin.crawler-monitor.sites.edit', ['monitoredSiteId' => $site->id]))->assertOk()
            ->assertDontSee('<img src=x onerror=bad()>', false);
    }

    public function test_management_get_and_one_time_post_pages_share_the_v3_dom_contract(): void
    {
        config()->set('geoflow.admin_ui_v3_enabled', true);
        $this->server();
        $this->site();
        $this->actingAs($this->admin(), 'admin');
        $registry = app(AdminUiRegistry::class);
        foreach ($this->managementRequests() as [$method, $name, $parameters]) {
            $identity = $registry->pageIdentity($name);
            if ($identity === null) {
                $this->assertSame('redirect', $registry->routeClassification($name), $name);

                continue;
            }
            $response = $this->call($method, route($name, $parameters), [
                ...$this->serverInput(), 'server_code' => 'second-node', 'confirm_rotation' => '1',
            ])->assertOk()->assertSee('data-gf-shell', false)->assertSee('data-admin-product-footer', false);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query('//main[@id="main-content"]//h1')->length, $name);
            $topbar = $xpath->query('//*[@data-gf-topbar-identity]');
            $this->assertSame(1, $topbar->length, $name);
            $this->assertSame($identity['icon'], $topbar->item(0)->getAttribute('data-page-icon'), $name);
            $this->assertSame($identity['body_heading'], $xpath->query('//*[@data-gf-page-heading]')->item(0)->getAttribute('data-gf-page-heading'), $name);
        }
    }

    public function test_thirty_two_aliases_are_accepted_and_paused_sites_go_to_the_unmatched_bucket(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $aliases = array_map(fn ($n) => 'alias'.$n.'.test', range(1, 32));
        $this->post(route('admin.crawler-monitor.sites.store'), [
            ...$this->siteInput(), 'domain_aliases' => implode("\n", $aliases),
        ])->assertRedirect();
        $site = CrawlerMonitoredSite::query()->sole();
        $this->assertSame($aliases, $site->domain_aliases);
        $this->server();
        $this->patch(route('admin.crawler-monitor.sites.update', ['monitoredSiteId' => $site->id]), [
            ...$this->siteInput(), 'status' => 'paused',
        ])->assertRedirect();
        $this->ingest('original-token')->assertStatus(202);
        $raw = CrawlerEventRaw::query()->sole();
        $this->assertNull($raw->monitored_site_id);
        $this->assertTrue($raw->is_unmatched);
        $this->assertDatabaseCount('crawler_daily_stats', 0);
        $this->get(route('admin.crawler-monitor.unmatched'))->assertOk()->assertSee('data-unmatched-host="alpha.test"', false);
    }

    public function test_management_mutations_require_csrf_even_for_a_super_admin(): void
    {
        $server = $this->server();
        $site = $this->site();
        $this->actingAs($this->admin(), 'admin');
        $this->app['env'] = 'local';
        foreach ($this->managementRequests() as [$method, $name, $parameters]) {
            if ($method !== 'GET') {
                $this->call($method, route($name, $parameters), [
                    ...$this->serverInput(), ...$this->siteInput(), 'confirm_rotation' => '1', 'confirm_delete' => '1',
                ])->assertStatus(419);
            }
        }
        $this->assertSame(hash('sha256', 'original-token'), $server->fresh()->ingest_token_hash);
        $this->assertSame('alpha.test', $site->fresh()->primary_domain);
        $this->assertDatabaseCount('crawler_servers', 1);
        $this->assertDatabaseCount('crawler_monitored_sites', 1);
    }

    public function test_unmatched_registration_follows_the_rendered_link_and_attributes_only_new_reports(): void
    {
        $this->server();
        $this->ingest('original-token')->assertStatus(202);
        $this->actingAs($this->admin(), 'admin');
        $page = $this->get(route('admin.crawler-monitor.unmatched'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $links = (new \DOMXPath($document))->query('//a[@data-unmatched-register="alpha.test"]');
        $this->assertSame(1, $links->length);
        $form = $this->get($links->item(0)->getAttribute('href'))->assertOk()
            ->assertSee('data-crawler-site-prefilled="alpha.test"', false);
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
        @$document->loadHTML($form->getContent());
        $xpath = new \DOMXPath($document);
        $domain = $xpath->query('//input[@name="primary_domain"]')->item(0)->getAttribute('value');
        $this->assertSame('alpha.test', $domain);
        $action = $xpath->query('//form[.//input[@name="primary_domain"]]')->item(0)->getAttribute('action');
        $this->post($action, [...$this->siteInput(), 'primary_domain' => $domain])->assertRedirect();
        $site = CrawlerMonitoredSite::query()->sole();
        $this->ingest('original-token')->assertStatus(202);
        $this->assertSame(1, CrawlerEventRaw::query()->whereNull('monitored_site_id')->where('is_unmatched', true)->count());
        $this->assertSame(1, CrawlerEventRaw::query()->where('monitored_site_id', $site->id)->where('is_unmatched', false)->count());
        $this->assertSame(1, CrawlerDailyStat::query()->sole()->request_count);
        $this->get(route('admin.crawler-monitor.unmatched'))->assertOk()
            ->assertViewHas('summary', ['hits' => 1, 'hosts' => 1])
            ->assertSee('data-unmatched-registered="'.$site->id.'"', false)
            ->assertDontSee('data-unmatched-register="alpha.test"', false);
    }

    public function test_ordinary_admins_cannot_follow_or_see_unmatched_registration_actions(): void
    {
        $this->server();
        $this->ingest('original-token')->assertStatus(202);
        $this->actingAs($this->admin('admin'), 'admin');
        $this->get(route('admin.crawler-monitor.unmatched'))->assertOk()
            ->assertSee('data-unmatched-host="alpha.test"', false)
            ->assertDontSee('data-unmatched-register=', false);
        $this->get(route('admin.crawler-monitor.sites.create', ['primary_domain' => 'alpha.test']))->assertForbidden();
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
    }

    public function test_ip_local_hosts_and_registered_aliases_do_not_offer_duplicate_registration(): void
    {
        $this->server();
        foreach (['203.0.113.7', 'localhost', 'paused.test', 'alias.test', 'stray.test'] as $host) {
            $this->ingest('original-token', $host)->assertStatus(202);
        }
        $paused = $this->site(['primary_domain' => 'paused.test', 'status' => 'paused']);
        $owner = $this->site(['primary_domain' => 'owner.test', 'domain_aliases' => ['alias.test']]);
        $this->actingAs($this->admin(), 'admin');
        $page = $this->get(route('admin.crawler-monitor.unmatched'))->assertOk()
            ->assertSee('data-unmatched-registered="'.$paused->id.'"', false)
            ->assertSee('data-unmatched-registered="'.$owner->id.'"', false)
            ->assertSee(__('admin.crawler_monitor.unmatched_registered_paused', ['name' => $paused->customer_name]));
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $links = (new \DOMXPath($document))->query('//a[@data-unmatched-register]');
        $this->assertSame(1, $links->length);
        $this->assertSame('stray.test', $links->item(0)->getAttribute('data-unmatched-register'));
        $this->assertSame(5, CrawlerEventRaw::query()->where('is_unmatched', true)->count());
    }

    public function test_site_prefill_normalizes_valid_domains_and_ignores_unusable_query_input(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->get(route('admin.crawler-monitor.sites.create', ['primary_domain' => 'https://EXAMPLE.test:443/docs']))
            ->assertOk()->assertViewHas('prefilledDomain', 'example.test')
            ->assertSee('value="example.test"', false);
        foreach (['203.0.113.7', 'localhost', '<script>alert(1)</script>', ['alpha.test']] as $input) {
            $this->get(route('admin.crawler-monitor.sites.create', ['primary_domain' => $input]))
                ->assertOk()->assertViewHas('prefilledDomain', null)
                ->assertDontSee('data-crawler-site-prefilled=', false)
                ->assertDontSee('<script>alert(1)</script>', false);
        }
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
    }

    public function test_operator_journey_uses_session_forms_without_a_management_api_token(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-21 12:00:00'));
        $this->auditTable();
        $admin = $this->admin();
        $this->app['env'] = 'local';
        $csrf = 'stage-c-session-csrf';
        $this->withSession(['_token' => $csrf])->post(route('admin.login.attempt'), [
            '_token' => $csrf, 'username' => $admin->username, 'password' => 'test-password', 'remember' => '0',
        ])->assertRedirect(route('admin.dashboard'));
        $csrf = session()->token();
        $this->get(route('admin.crawler-monitor.servers.create'))->assertOk();
        $deployment = $this->post(route('admin.crawler-monitor.servers.store'), ['_token' => $csrf, ...$this->serverInput()])->assertOk();
        $plain = $this->responseToken($deployment);
        $deployment->assertSee('id="crawler-copy-linux_baota_command"', false)
            ->assertSee('id="crawler-copy-windows_baota_command"', false)
            ->assertSee('id="crawler-copy-cron_fallback_command"', false);
        $this->ingest($plain)->assertStatus(202)->assertJsonPath('data.accepted_count', 1);
        $page = $this->get(route('admin.crawler-monitor.unmatched'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $links = (new \DOMXPath($document))->query('//a[@data-unmatched-register="alpha.test"]');
        $this->assertSame(1, $links->length);
        $this->get($links->item(0)->getAttribute('href'))->assertOk()->assertSee('value="alpha.test"', false);
        $this->post(route('admin.crawler-monitor.sites.store'), ['_token' => $csrf, ...$this->siteInput()])->assertRedirect();
        $site = CrawlerMonitoredSite::query()->sole();
        $this->ingest($plain)->assertStatus(202)->assertJsonPath('data.accepted_count', 1);
        $this->get(route('admin.crawler-monitor.index', ['period' => '1d', 'monitored_site_id' => $site->id]))
            ->assertOk()->assertSee('GPTBot')->assertSee('/docs')
            ->assertViewHas('overview', fn (array $data): bool => $data['summary']['total_requests'] === 1
                && $data['daily_trend'][0]['total'] === 1 && $data['fleet']['unmatched_hits'] === 1);
        $this->get(route('admin.crawler-monitor.unmatched'))->assertOk()->assertViewHas('summary', ['hits' => 1, 'hosts' => 1]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertStringNotContainsString($plain, json_encode(session()->all(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($plain, AdminActivityLog::query()->get()->toJson());
        fwrite(STDOUT, "\nCHAIN login=302 server-form=200 server-create=200 commands=3 token=once ingest-before=202 unmatched-link=1 prefill=200 site-create=302 ingest-after=202 daily=1 historical-unmatched=1 management-api-tokens=0 csrf=enabled\n");
    }

    public function test_csv_export_matches_the_selected_site_and_custom_dates_without_exposing_credentials(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-20 12:00:00'));
        $server = $this->server();
        $alpha = $this->site();
        $this->site(['primary_domain' => 'beta.test']);
        $this->ingest('original-token')->assertStatus(202);
        $this->travelTo(new \DateTimeImmutable('2026-12-21 12:00:00'));
        $this->ingest('original-token')->assertStatus(202);
        $this->ingest('original-token', 'beta.test')->assertStatus(202);
        $this->actingAs($this->admin('admin'), 'admin');
        $query = ['date_from' => '2026-12-20', 'date_to' => '2026-12-21', 'monitored_site_id' => $alpha->id];
        $response = $this->get(route('admin.crawler-monitor.export', $query))->assertOk()->assertStreamed()
            ->assertDownload('crawler-monitor-daily-2026-12-20-2026-12-21-site-'.$alpha->id.'.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertSame([
            'date,total,live_rag_fetch,search_index,training,scraper_tool,mixed,other_ai,bytes,errors',
            '2026-12-20,1,0,0,1,0,0,0,0,0', '2026-12-21,1,0,0,1,0,0,0,0,0',
        ], explode("\n", trim(str_replace("\r\n", "\n", $content))));
        $this->assertStringNotContainsString($server->ingest_token_hash, $content);
        $this->assertStringNotContainsString('original-token', $content);
        $this->get(route('admin.crawler-monitor.index', $query))->assertOk()->assertSee(route('admin.crawler-monitor.export', $query));
        $this->assertSame('download', app(AdminUiRegistry::class)->routeClassification('admin.crawler-monitor.export'));
        $this->assertFalse(app(AdminUiRegistry::class)->shouldRememberRoute('admin.crawler-monitor.export'));
    }

    public function test_csv_export_requires_login_and_renders_zero_daily_rows_for_an_empty_site(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-21 12:00:00'));
        $this->get(route('admin.crawler-monitor.export'))->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin('admin'), 'admin');
        $response = $this->get(route('admin.crawler-monitor.export', ['period' => '1d', 'monitored_site_id' => 999]))
            ->assertOk()->assertStreamed();
        $this->assertSame([
            'date,total,live_rag_fetch,search_index,training,scraper_tool,mixed,other_ai,bytes,errors',
            '2026-12-21,0,0,0,0,0,0,0,0,0',
        ], explode("\n", trim(str_replace("\r\n", "\n", $response->streamedContent()))));
        $this->assertDatabaseCount('crawler_servers', 0);
        $this->assertDatabaseCount('crawler_monitored_sites', 0);
    }

    private function managementRequests(): array
    {
        return [
            ['GET', 'admin.crawler-monitor.servers.index', []], ['GET', 'admin.crawler-monitor.servers.create', []],
            ['POST', 'admin.crawler-monitor.servers.store', []], ['GET', 'admin.crawler-monitor.servers.edit', ['serverId' => 1]],
            ['PATCH', 'admin.crawler-monitor.servers.update', ['serverId' => 1]],
            ['GET', 'admin.crawler-monitor.servers.deployment', ['serverId' => 1]],
            ['POST', 'admin.crawler-monitor.servers.rotate', ['serverId' => 1]],
            ['GET', 'admin.crawler-monitor.sites.index', []], ['GET', 'admin.crawler-monitor.sites.create', []],
            ['POST', 'admin.crawler-monitor.sites.store', []], ['GET', 'admin.crawler-monitor.sites.edit', ['monitoredSiteId' => 1]],
            ['PATCH', 'admin.crawler-monitor.sites.update', ['monitoredSiteId' => 1]],
            ['DELETE', 'admin.crawler-monitor.sites.destroy', ['monitoredSiteId' => 1]],
        ];
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::query()->create([
            'username' => 'management-'.$role, 'password' => 'test-password', 'display_name' => 'Management reviewer',
            'email' => $role.'@example.test', 'role' => $role, 'status' => 'active',
        ]);
    }

    private function server(array $override = []): CrawlerServer
    {
        return CrawlerServer::query()->create([
            ...$this->serverInput(), 'ingest_token_hash' => hash('sha256', 'original-token'), 'token_prefix' => 'original-tok', ...$override,
        ]);
    }

    private function site(array $override = []): CrawlerMonitoredSite
    {
        return CrawlerMonitoredSite::query()->create([...$this->siteInput(), 'domain_aliases' => [], ...$override]);
    }

    private function serverInput(): array
    {
        return ['server_code' => 'node-one', 'name' => 'Collector', 'environment' => 'linux_baota', 'status' => 'active'];
    }

    private function siteInput(): array
    {
        return ['customer_name' => 'Customer', 'primary_domain' => 'alpha.test', 'domain_aliases' => '', 'strip_query_params' => '1', 'status' => 'active'];
    }

    private function responseToken(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/gfc_[a-z0-9]{44}/', $response->getContent(), $match));

        return $match[0];
    }

    private function ingest(string $token, string $host = 'alpha.test'): TestResponse
    {
        return $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ], json_encode([['time' => now()->toIso8601String(), 'host' => $host, 'uri' => '/docs', 'status' => 200, 'ua' => 'GPTBot/1.2']], JSON_THROW_ON_ERROR));
    }

    private function auditTable(): void
    {
        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('admin_username', 50);
            $table->string('admin_role', 20);
            $table->string('action', 120);
            $table->string('request_method', 10);
            $table->string('page');
            $table->string('target_type', 50);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address', 64);
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
    }
}
