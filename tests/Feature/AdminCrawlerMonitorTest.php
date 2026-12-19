<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CrawlerDailyStat;
use App\Models\CrawlerDailyTopUrl;
use App\Models\CrawlerEventRaw;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use App\Support\AdminUiRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCrawlerMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_reach_the_crawler_monitor_pages(): void
    {
        $this->get(route('admin.crawler-monitor.index'))->assertRedirect();
        $this->get(route('admin.crawler-monitor.unmatched'))->assertRedirect();

        $this->assertGuest('admin');
    }

    public function test_both_pages_render_empty_states_on_a_fresh_database(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index'))
            ->assertOk()
            ->assertSee('data-crawler-monitor-overview', false)
            ->assertSee('data-crawler-monitor-empty', false)
            ->assertDontSee('data-crawler-monitor-unmatched-banner', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.unmatched'))
            ->assertOk()
            ->assertSee('data-crawler-monitor-unmatched', false)
            ->assertSee('data-crawler-monitor-unmatched-empty', false);
    }

    public function test_read_only_pages_are_open_to_every_admin_and_registered_in_the_sidebar(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin(['role' => 'admin']);

        $this->actingAs($admin, 'admin')->get(route('admin.crawler-monitor.index'))->assertOk();
        $this->actingAs($admin, 'admin')->get(route('admin.crawler-monitor.unmatched'))->assertOk();

        $item = collect(app(AdminUiRegistry::class)->navigation($admin))
            ->pluck('items')
            ->flatten(1)
            ->firstWhere('key', 'crawler_monitor');

        $this->assertIsArray($item);
        $this->assertSame('admin.crawler-monitor.index', $item['route']);
        $this->assertFalse($item['protected']);
        $this->assertSame('shell', app(AdminUiRegistry::class)->routeClassification('admin.crawler-monitor.index'));
        $this->assertTrue(app(AdminUiRegistry::class)->shouldRememberRoute('admin.crawler-monitor.unmatched'));
    }

    public function test_overview_aggregates_fleet_state_and_site_telemetry(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $this->server();
        $this->server(['name' => '停滞节点', 'last_seen_at' => Carbon::now()->subHours(6)]);
        $site = $this->site(['customer_name' => '加客源', 'primary_domain' => 'jiakeyuan.test']);
        $this->stat($site, Carbon::now()->toDateString(), ['bot_name' => 'GPTBot', 'request_count' => 1200]);
        $this->topUrl($site, Carbon::now()->toDateString(), ['path_clean' => '/docs/geo', 'request_count' => 700]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index'))
            ->assertOk()
            ->assertViewHas('overview', fn (array $overview): bool => $overview['fleet']['servers_total'] === 2
                && $overview['fleet']['servers_online'] === 1
                && $overview['summary']['total_requests'] === 1200
                && $overview['categories'][0]['category'] === 'training')
            ->assertSee('1 / 2')
            ->assertSee('1,200')
            ->assertSee('GPTBot')
            ->assertSee('/docs/geo')
            ->assertSee('jiakeyuan.test')
            ->assertSee('2026-12-19');
    }

    public function test_period_and_custom_range_switching_scopes_the_reported_rows(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $site = $this->site();
        $this->stat($site, Carbon::now()->toDateString(), ['bot_name' => 'TodayBot']);
        $this->stat($site, Carbon::now()->subDays(10)->toDateString(), ['bot_name' => 'OldBot']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['period' => '1d']))
            ->assertOk()
            ->assertViewHas('range', fn (array $range): bool => $range['period'] === '1d'
                && $range['days'] === 1
                && $range['date_from'] === '2026-12-19')
            ->assertSee('TodayBot')
            ->assertDontSee('OldBot');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['period' => 'bogus']))
            ->assertOk()
            ->assertViewHas('range', fn (array $range): bool => $range['period'] === '7d' && $range['days'] === 7)
            ->assertSee('TodayBot')
            ->assertDontSee('OldBot');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['period' => '30d']))
            ->assertOk()
            ->assertViewHas('range', fn (array $range): bool => $range['period'] === '30d' && $range['days'] === 30)
            ->assertSee('TodayBot')
            ->assertSee('OldBot');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['date_from' => '2026-01-01', 'date_to' => '2026-12-19']))
            ->assertOk()
            ->assertViewHas('range', fn (array $range): bool => $range['period'] === 'custom'
                && $range['days'] === 90
                && $range['date_from'] === '2026-09-21'
                && $range['date_to'] === '2026-12-19');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['date_from' => '2026-12-01']))
            ->assertOk()
            ->assertViewHas('range', fn (array $range): bool => $range['period'] === '7d');
    }

    public function test_monitored_site_filter_scopes_the_telemetry(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $kept = $this->site(['customer_name' => '甲客户', 'primary_domain' => 'alpha.test']);
        $dropped = $this->site(['customer_name' => '乙客户', 'primary_domain' => 'beta.test']);
        $this->stat($kept, Carbon::now()->toDateString(), ['bot_name' => 'AlphaBot']);
        $this->stat($dropped, Carbon::now()->toDateString(), ['bot_name' => 'BetaBot']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['monitored_site_id' => $kept->id]))
            ->assertOk()
            ->assertViewHas('monitoredSiteId', $kept->id)
            ->assertSee('AlphaBot')
            ->assertDontSee('BetaBot');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['monitored_site_id' => '999999']))
            ->assertOk()
            ->assertDontSee('AlphaBot')
            ->assertSee('data-crawler-monitor-empty', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index', ['monitored_site_id' => 'not-an-id']))
            ->assertOk()
            ->assertViewHas('monitoredSiteId', null)
            ->assertSee('AlphaBot')
            ->assertSee('BetaBot');
    }

    public function test_unmatched_bucket_is_alerted_and_listed_without_matched_hosts(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $server = $this->server(['name' => '杭州采集节点']);
        $site = $this->site();
        $this->raw($server, null, 'stray-one.test', true, ['bot_name' => 'CCBot']);
        $this->raw($server, null, 'stray-one.test', true, ['ip' => '203.0.113.9']);
        $this->raw($server, null, '203.0.113.7', true);
        $this->raw($server, $site->id, 'attributed.test', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.index'))
            ->assertOk()
            ->assertViewHas('overview', fn (array $overview): bool => $overview['fleet']['unmatched_hits'] === 3
                && $overview['fleet']['unmatched_hosts_count'] === 2)
            ->assertSee('data-crawler-monitor-unmatched-banner', false)
            ->assertSee('未归属隔离桶');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.unmatched'))
            ->assertOk()
            ->assertViewHas('summary', ['hits' => 3, 'hosts' => 2])
            ->assertSee('data-unmatched-host="stray-one.test"', false)
            ->assertSee('data-unmatched-host="203.0.113.7"', false)
            ->assertDontSee('data-unmatched-host="attributed.test"', false)
            ->assertSee('杭州采集节点')
            ->assertSee('直连 IP');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.unmatched', ['limit' => '1']))
            ->assertOk()
            ->assertViewHas('limit', 1)
            ->assertSee('data-unmatched-host="stray-one.test"', false)
            ->assertDontSee('data-unmatched-host="203.0.113.7"', false);
    }

    public function test_unmatched_page_honours_the_selected_range(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $server = $this->server();
        $this->raw($server, null, 'recent.test', true);
        $this->raw($server, null, 'ancient.test', true, [
            'event_at' => Carbon::now()->subDays(20),
            'stat_date' => Carbon::now()->subDays(20)->toDateString(),
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.crawler-monitor.unmatched', ['period' => '1d']))
            ->assertOk()
            ->assertSee('data-unmatched-host="recent.test"', false)
            ->assertDontSee('data-unmatched-host="ancient.test"', false);
    }

    public function test_ingest_credentials_never_reach_the_read_only_pages(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $admin = $this->admin();
        $server = $this->server([
            'token_prefix' => 'gfc_LEAKCHECK9',
            'ingest_token_hash' => hash('sha256', 'gfc_LEAKCHECK9plaintext'),
        ]);
        $this->raw($server, null, 'stray.test', true);

        $this->actingAs($admin, 'admin')->get(route('admin.crawler-monitor.index'))
            ->assertOk()
            ->assertSee('data-crawler-monitor-overview', false)
            ->assertDontSee('gfc_LEAKCHECK9')
            ->assertDontSee($server->ingest_token_hash);
        $this->actingAs($admin, 'admin')->get(route('admin.crawler-monitor.unmatched'))
            ->assertOk()
            ->assertSee('data-unmatched-host="stray.test"', false)
            ->assertDontSee('gfc_LEAKCHECK9')
            ->assertDontSee($server->ingest_token_hash);
    }

    public function test_both_pages_meet_the_v3_shell_dom_contract(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        config()->set('geoflow.admin_ui_v3_enabled', true);
        $admin = $this->admin();
        $server = $this->server();
        $this->raw($server, null, 'stray.test', true);
        $registry = app(AdminUiRegistry::class);

        foreach ([
            'admin.crawler-monitor.index' => 'crawler_monitor',
            'admin.crawler-monitor.unmatched' => 'crawler_monitor_unmatched',
        ] as $routeName => $identityKey) {
            $response = $this->actingAs($admin, 'admin')->get(route($routeName))->assertOk();
            $response->assertSee('data-gf-shell', false);
            $response->assertSee('data-admin-product-footer', false);

            $document = new \DOMDocument;
            @$document->loadHTML((string) $response->getContent());
            $xpath = new \DOMXPath($document);
            $identity = $registry->pageIdentity($routeName);

            $this->assertSame($identityKey, $identity['key'], $routeName);
            $this->assertSame(1, $xpath->query('//main[@id="main-content"]//h1')?->length, $routeName.' must render exactly one page title');
            $topbar = $xpath->query('//*[@data-gf-topbar-identity]');
            $this->assertSame(1, $topbar?->length, $routeName.' must render one topbar identity');
            $this->assertSame($identity['icon'], $topbar?->item(0)?->attributes?->getNamedItem('data-page-icon')?->nodeValue, $routeName);
            $this->assertStringContainsString($identity['title'], $topbar?->item(0)?->textContent ?? '', $routeName);
            $heading = $xpath->query('//main[@id="main-content"]//*[@data-gf-page-heading]')?->item(0);
            $this->assertSame($identity['body_heading'], $heading?->attributes?->getNamedItem('data-gf-page-heading')?->nodeValue, $routeName);
            $this->assertSame(0, $xpath->query('//*[@data-settings-navigation]')?->length, $routeName);
        }
    }

    private function admin(array $attributes = []): Admin
    {
        return Admin::query()->create([
            'username' => 'cm-'.Str::random(8),
            'password' => 'safe-password-123',
            'email' => 'cm-'.Str::random(6).'@example.test',
            'display_name' => '爬虫遥测管理员',
            'role' => 'super_admin',
            'status' => 'active',
            ...$attributes,
        ]);
    }

    private function server(array $attributes = []): CrawlerServer
    {
        return CrawlerServer::query()->create([
            'server_code' => 'srv-'.Str::lower(Str::random(8)),
            'name' => '采集节点',
            'ingest_token_hash' => hash('sha256', 'gfc_'.Str::random(32)),
            'token_prefix' => 'gfc_'.Str::lower(Str::random(6)),
            'status' => CrawlerServer::STATUS_ACTIVE,
            'last_seen_at' => Carbon::now(),
            ...$attributes,
        ]);
    }

    private function site(array $attributes = []): CrawlerMonitoredSite
    {
        return CrawlerMonitoredSite::query()->create([
            'customer_name' => '示例客户',
            'primary_domain' => Str::lower(Str::random(8)).'.test',
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
            ...$attributes,
        ]);
    }

    private function stat(CrawlerMonitoredSite $site, string $date, array $overrides = []): void
    {
        CrawlerDailyStat::query()->create([
            'monitored_site_id' => $site->id,
            'stat_date' => $date,
            'bot_name' => 'SampleBot',
            'bot_category' => 'training',
            'request_count' => 100,
            'bytes_sent_total' => 4096,
            'request_time_ms_total' => 2000,
            'status_2xx_count' => 96,
            'status_4xx_count' => 3,
            'status_5xx_count' => 1,
            'robots_txt_hits' => 12,
            ...$overrides,
        ]);
    }

    private function topUrl(CrawlerMonitoredSite $site, string $date, array $overrides = []): void
    {
        CrawlerDailyTopUrl::query()->create([
            'monitored_site_id' => $site->id,
            'stat_date' => $date,
            'path_hash' => hash('sha256', $overrides['path_clean'] ?? '/'),
            'path_clean' => '/',
            'request_count' => 10,
            'live_rag_count' => 1,
            'search_index_count' => 2,
            'training_count' => 7,
            'bytes_sent_total' => 1024,
            'error_count' => 0,
            'last_bot_name' => 'SampleBot',
            'last_seen_at' => Carbon::now(),
            ...$overrides,
        ]);
    }

    private function raw(CrawlerServer $server, ?int $monitoredSiteId, string $host, bool $unmatched, array $overrides = []): void
    {
        CrawlerEventRaw::query()->create([
            'server_id' => $server->id,
            'monitored_site_id' => $monitoredSiteId,
            'event_at' => Carbon::now(),
            'stat_date' => Carbon::now()->toDateString(),
            'host' => $host,
            'ip' => '203.0.113.5',
            'bot_name' => 'SampleBot',
            'bot_category' => 'training',
            'method' => 'GET',
            'path_clean' => '/',
            'path_hash' => hash('sha256', '/'),
            'status_code' => 200,
            'bytes_sent' => 2048,
            'request_time_ms' => 20,
            'user_agent' => 'Mozilla/5.0 (compatible; crawler-monitor-test)',
            'ua_hash' => hash('sha256', 'crawler-monitor-test'),
            'is_unmatched' => $unmatched,
            ...$overrides,
        ]);
    }
}
