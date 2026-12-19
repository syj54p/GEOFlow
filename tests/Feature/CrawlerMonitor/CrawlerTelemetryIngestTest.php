<?php

declare(strict_types=1);

namespace Tests\Feature\CrawlerMonitor;

use App\Models\CrawlerDailyStat;
use App\Models\CrawlerDailyTopUrl;
use App\Models\CrawlerEventRaw;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 外部客户生产机 AI 爬虫接收网关、同机多站拆包、原子预聚合与滚动清理集成测试。
 */
class CrawlerTelemetryIngestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{server: CrawlerServer, plain_token: string}
     */
    private function createServer(string $code = 'srv-aliyun-hn-01', string $status = CrawlerServer::STATUS_ACTIVE): array
    {
        $issued = CrawlerServer::generateIngestToken();

        $server = CrawlerServer::query()->create([
            'server_code' => $code,
            'name' => '华南共享多站机',
            'environment' => 'linux_baota',
            'ip_hint' => '120.24.10.1',
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
            'status' => $status,
        ]);

        return ['server' => $server, 'plain_token' => $issued['plain_token']];
    }

    public function test_ingest_requires_valid_active_server_token_and_matching_server_code(): void
    {
        $payload = json_encode([[
            'time' => '2026-12-01T08:00:00+08:00',
            'host' => 'www.alpha.com',
            'ip' => '20.171.207.1',
            'bot' => 'GPTBot',
            'uri' => '/docs/guide',
            'status' => 200,
            'bytes' => 12000,
            'rt' => 0.125,
            'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2)',
        ]], JSON_THROW_ON_ERROR);

        // 1. 缺少 Authorization → 401
        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertUnauthorized();

        // 2. 错误 Token → 401
        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer gfc_invalid_token_value',
        ], $payload)->assertUnauthorized();

        // 3. 停用服务器 → 403
        $disabled = $this->createServer('srv-disabled-01', CrawlerServer::STATUS_DISABLED);
        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$disabled['plain_token'],
        ], $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'crawler_server_disabled');

        // 4. X-Crawler-Server-Code 与 Token 不匹配 → 403
        $active = $this->createServer('srv-active-01');
        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$active['plain_token'],
            'HTTP_X_CRAWLER_SERVER_CODE' => 'srv-other-99',
        ], $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'crawler_server_mismatch');
    }

    public function test_gzip_vector_batch_splits_multi_site_hosts_isolates_unmatched_and_accumulates_stats(): void
    {
        $created = $this->createServer('srv-shared-01');
        $server = $created['server'];
        $token = $created['plain_token'];

        $siteA = CrawlerMonitoredSite::query()->create([
            'site_id' => 101,
            'customer_name' => '湖南阳光电气',
            'primary_domain' => 'hnnxygdq.com',
            'domain_aliases' => ['www.hnnxygdq.com'],
            'strip_query_params' => true,
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
        ]);

        $siteB = CrawlerMonitoredSite::query()->create([
            'site_id' => 202,
            'customer_name' => '渝上铺餐饮',
            'primary_domain' => 'yushangpu.com',
            'domain_aliases' => ['m.yushangpu.com'],
            'strip_query_params' => true,
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
        ]);

        $batch1 = [
            // 站点 A（别名 + 大写 + 端口 + 带垃圾 query）
            [
                'time' => '2026-12-01T10:00:00+08:00',
                'host' => 'WWW.HNNXYGDQ.COM:443',
                'ip' => '20.171.207.10',
                'method' => 'GET',
                'uri' => '/web/products/transformer?utm_source=chatgpt&spm=123',
                'status' => 200,
                'bytes' => 24000,
                'rt' => 0.120,
                'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (compatible; ChatGPT-User/1.0)',
            ],
            // 站点 A（主域名 robots.txt）
            [
                'time' => '2026-12-01T10:05:00+08:00',
                'host' => 'hnnxygdq.com',
                'ip' => '20.171.207.11',
                'method' => 'GET',
                'uri' => '/robots.txt',
                'status' => 200,
                'bytes' => 512,
                'rt' => 0.015,
                'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2)',
            ],
            // 站点 B（同机另一客户）
            [
                'time' => '2026-12-01T10:06:00+08:00',
                'host' => 'm.yushangpu.com',
                'ip' => '3.224.220.101',
                'method' => 'GET',
                'uri' => '/brand/franchise',
                'status' => 502,
                'bytes' => 1024,
                'rt' => 1.500,
                'ua' => 'Mozilla/5.0 (compatible; PerplexityBot/1.0)',
            ],
            // 未登记公网 IP 直扫 → 必须落入隔离桶，严禁混入任何站点
            [
                'time' => '2026-12-01T10:07:00+08:00',
                'host' => '120.24.10.1',
                'ip' => '45.10.20.30',
                'method' => 'GET',
                'uri' => '/.env',
                'status' => 404,
                'bytes' => 300,
                'rt' => 0.005,
                'ua' => 'Mozilla/5.0 (compatible; Bytespider)',
            ],
        ];

        $gzipped = gzencode(json_encode($batch1, JSON_THROW_ON_ERROR));
        $this->assertIsString($gzipped);

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_CONTENT_ENCODING' => 'gzip',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_X_CRAWLER_SERVER_CODE' => 'srv-shared-01',
        ], $gzipped)
            ->assertStatus(202)
            ->assertJsonPath('data.accepted_count', 4)
            ->assertJsonPath('data.queued', true);

        // 第二批 NDJSON 上报（验证增量 UPSERT 累加而非覆盖）
        $ndjson = json_encode([
            'time' => '2026-12-01T11:00:00+08:00',
            'host' => 'www.hnnxygdq.com',
            'ip' => '20.171.207.12',
            'uri' => '/web/products/transformer?ref=again',
            'status' => 200,
            'bytes' => 26000,
            'rt' => 0.180,
            'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (compatible; ChatGPT-User/1.0)',
        ], JSON_THROW_ON_ERROR)."\n";

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/x-ndjson',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_X_CRAWLER_SERVER_CODE' => 'srv-shared-01',
        ], $ndjson)->assertStatus(202);

        // 核验明细总条数与隔离桶
        $this->assertSame(5, CrawlerEventRaw::query()->count());
        $this->assertSame(1, CrawlerEventRaw::query()->where('is_unmatched', true)->whereNull('monitored_site_id')->count());

        // 核验站点 A 的 ChatGPT-User 聚合累加结果（2 次请求，总字节 50000，总耗时 300ms）
        $statA = CrawlerDailyStat::query()
            ->where('monitored_site_id', $siteA->id)
            ->where('bot_name', 'ChatGPT-User')
            ->firstOrFail();
        $this->assertSame(2, $statA->request_count);
        $this->assertSame(50000, $statA->bytes_sent_total);
        $this->assertSame(300, $statA->request_time_ms_total);
        $this->assertSame(2, $statA->status_2xx_count);

        // 核验站点 A 的 robots.txt 命中
        $statARobots = CrawlerDailyStat::query()
            ->where('monitored_site_id', $siteA->id)
            ->where('bot_name', 'GPTBot')
            ->firstOrFail();
        $this->assertSame(1, $statARobots->robots_txt_hits);

        // 核验站点 A 的 Top URL 合并清洗（两次不同 query 归并到同一 path_clean）
        $topUrlA = CrawlerDailyTopUrl::query()
            ->where('monitored_site_id', $siteA->id)
            ->where('path_clean', '/web/products/transformer')
            ->firstOrFail();
        $this->assertSame(2, $topUrlA->request_count);
        $this->assertSame(2, $topUrlA->live_rag_count);
        $this->assertSame(50000, $topUrlA->bytes_sent_total);

        // 核验站点 B 的 5xx 统计
        $statB = CrawlerDailyStat::query()
            ->where('monitored_site_id', $siteB->id)
            ->where('bot_name', 'PerplexityBot')
            ->firstOrFail();
        $this->assertSame(1, $statB->status_5xx_count);

        // 核验服务器心跳与累计条数
        $server->refresh();
        $this->assertNotNull($server->last_seen_at);
        $this->assertSame(5, $server->total_events_ingested);
    }

    public function test_ingest_rejects_oversized_batch_and_prune_command_preserves_aggregates(): void
    {
        $created = $this->createServer('srv-prune-01');
        $site = CrawlerMonitoredSite::query()->create([
            'site_id' => 303,
            'customer_name' => '测试客户',
            'primary_domain' => 'prune-test.com',
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
        ]);

        // 超过单批上限测试
        config()->set('geoflow.crawler_monitor.ingest_max_batch_events', 2);
        $threeEvents = json_encode([
            ['host' => 'prune-test.com', 'ua' => 'GPTBot/1.2'],
            ['host' => 'prune-test.com', 'ua' => 'GPTBot/1.2'],
            ['host' => 'prune-test.com', 'ua' => 'GPTBot/1.2'],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$created['plain_token'],
        ], $threeEvents)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'batch_too_large');

        // 插入 20 天前和今天的明细 + 日统计，验证清理命令只删过期明细
        config()->set('geoflow.crawler_monitor.ingest_max_batch_events', 100);
        $oldDate = now()->subDays(20)->toIso8601String();
        $todayDate = now()->toIso8601String();

        $events = json_encode([
            ['time' => $oldDate, 'host' => 'prune-test.com', 'uri' => '/old', 'ua' => 'GPTBot/1.2'],
            ['time' => $todayDate, 'host' => 'prune-test.com', 'uri' => '/new', 'ua' => 'GPTBot/1.2'],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$created['plain_token'],
        ], $events)->assertStatus(202);

        $this->assertSame(2, CrawlerEventRaw::query()->count());
        $this->assertSame(2, CrawlerDailyStat::query()->where('monitored_site_id', $site->id)->count());

        $this->artisan('geoflow:prune-crawler-raw-events', ['--days' => 14])->assertSuccessful();

        $this->assertSame(1, CrawlerEventRaw::query()->count());
        $this->assertSame('/new', CrawlerEventRaw::query()->firstOrFail()->path_clean);
        // 日聚合表必须完整保留
        $this->assertSame(2, CrawlerDailyStat::query()->where('monitored_site_id', $site->id)->count());
    }
}
