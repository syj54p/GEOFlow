<?php

declare(strict_types=1);

namespace Tests\Feature\CrawlerMonitor;

use App\Models\Admin;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use App\Services\GeoFlow\CrawlerMonitor\CrawlerIngestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AI 爬虫监管 API 多租户隔离（df_geo_bridge 客户后台）与内部运维管理面集成测试。
 */
class CrawlerMonitorApiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'crawler_admin'): Admin
    {
        return Admin::query()->create([
            'username' => $username,
            'password' => 'secret',
            'email' => "{$username}@example.com",
            'display_name' => 'Crawler Admin',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    /**
     * @param  list<string>  $scopes
     */
    private function createToken(Admin $admin, array $scopes, ?int $siteId = null): string
    {
        $token = $admin->createToken('crawler-test-token', $scopes);
        if ($siteId !== null) {
            $token->accessToken->forceFill(['site_id' => $siteId])->save();
        }

        return $token->plainTextToken;
    }

    public function test_tenant_endpoints_strictly_isolate_data_by_site_id(): void
    {
        $admin = $this->createAdmin('tenant_iso');

        $issued = CrawlerServer::generateIngestToken();
        $server = CrawlerServer::query()->create([
            'server_code' => 'srv-iso-01',
            'name' => '共享服务器',
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
            'status' => CrawlerServer::STATUS_ACTIVE,
        ]);

        $site100 = CrawlerMonitoredSite::query()->create([
            'site_id' => 100,
            'customer_name' => '客户 A',
            'primary_domain' => 'client-a.com',
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
        ]);

        $site200 = CrawlerMonitoredSite::query()->create([
            'site_id' => 200,
            'customer_name' => '客户 B',
            'primary_domain' => 'client-b.com',
            'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
        ]);

        $today = now()->toIso8601String();
        app(CrawlerIngestService::class)->processBatch($server->id, [
            ['time' => $today, 'host' => 'client-a.com', 'uri' => '/a-product', 'status' => 200, 'bytes' => 1000, 'ua' => 'ChatGPT-User/1.0'],
            ['time' => $today, 'host' => 'client-a.com', 'uri' => '/a-product', 'status' => 200, 'bytes' => 2000, 'ua' => 'GPTBot/1.2'],
            ['time' => $today, 'host' => 'client-b.com', 'uri' => '/b-secret', 'status' => 200, 'bytes' => 9000, 'ua' => 'PerplexityBot/1.0'],
            ['time' => $today, 'host' => '8.8.8.8', 'uri' => '/scan', 'status' => 404, 'bytes' => 100, 'ua' => 'Bytespider'],
        ]);

        $tokenA = $this->createToken($admin, ['crawler-monitor:read'], 100);
        $tokenC = $this->createToken($admin, ['crawler-monitor:read'], 999);
        $tokenNoScope = $this->createToken($admin, ['brand-monitor:read'], 100);

        // 客户 A 只能看到自己的 2 条请求、3000 字节
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->getJson('/api/v1/crawler-monitor/overview?period=7d')
            ->assertOk()
            ->assertJsonPath('data.tenant_site_id', 100)
            ->assertJsonPath('data.summary.total_requests', 2)
            ->assertJsonPath('data.summary.live_rag_requests', 1)
            ->assertJsonPath('data.summary.training_requests', 1)
            ->assertJsonPath('data.summary.total_bytes', 3000);

        // 客户 A Top URLs 不包含客户 B 的 /b-secret
        $topUrlsResp = $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->getJson('/api/v1/crawler-monitor/top-urls?period=7d')
            ->assertOk();
        $this->assertCount(1, $topUrlsResp->json('data.items'));
        $this->assertSame('/a-product', $topUrlsResp->json('data.items.0.path'));

        // 客户 A 尝试显式传客户 B 的 monitored_site_id → 403 越权拦截
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->getJson('/api/v1/crawler-monitor/overview?monitored_site_id='.$site200->id)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'tenant_site_forbidden');

        // 未绑定监控站点的客户 999 返回零值空结构（fail-closed）
        $this->withHeader('Authorization', 'Bearer '.$tokenC)
            ->getJson('/api/v1/crawler-monitor/overview?period=7d')
            ->assertOk()
            ->assertJsonPath('data.summary.total_requests', 0)
            ->assertJsonCount(0, 'data.sites');

        // 缺少 crawler-monitor:read scope → 403
        $this->withHeader('Authorization', 'Bearer '.$tokenNoScope)
            ->getJson('/api/v1/crawler-monitor/overview')
            ->assertForbidden();

        // 核验客户 A 合法指定自己的 monitored_site_id 可通过
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->getJson('/api/v1/crawler-monitor/bots?monitored_site_id='.$site100->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
    }

    public function test_admin_lifecycle_server_provisioning_token_rotation_site_routing_and_unmatched_hosts(): void
    {
        $admin = $this->createAdmin('ops_manager');
        $manageToken = $this->createToken($admin, ['crawler-monitor:manage']);

        // 1. 注册服务器节点并获取一次性明文 Token 与部署包
        $createResp = $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->postJson('/api/v1/crawler-monitor/admin/servers', [
                'server_code' => 'srv-ops-01',
                'name' => '长沙宝塔生产机',
                'environment' => 'linux_baota',
                'ip_hint' => '119.29.10.2',
            ])
            ->assertCreated();

        $serverId = (int) $createResp->json('data.server.id');
        $initialToken = (string) $createResp->json('data.ingest_token');
        $this->assertStringStartsWith('gfc_', $initialToken);
        $this->assertStringContainsString('srv-ops-01', (string) $createResp->json('data.deployment_bundle.vector_linux_toml'));

        // 2. 登记监控站点与别名
        $siteResp = $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->postJson('/api/v1/crawler-monitor/admin/sites', [
                'site_id' => 501,
                'customer_name' => '阳光电气',
                'primary_domain' => 'hnnxygdq.com',
                'domain_aliases' => ['www.hnnxygdq.com'],
            ])
            ->assertCreated();
        $this->assertSame('hnnxygdq.com', $siteResp->json('data.primary_domain'));

        // 重复域名绑定到其他站点必须 409 拒绝
        $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->postJson('/api/v1/crawler-monitor/admin/sites', [
                'site_id' => 502,
                'customer_name' => '冲突站点',
                'primary_domain' => 'www.hnnxygdq.com',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'domain_conflict');

        // 3. 用初始 Token 上报一条已匹配 + 一条未归属域名
        $payload = json_encode([
            ['time' => now()->toIso8601String(), 'host' => 'www.hnnxygdq.com', 'uri' => '/web/', 'ua' => 'OAI-SearchBot/1.0'],
            ['time' => now()->toIso8601String(), 'host' => 'rogue.unknown-host.test', 'uri' => '/wp-login.php', 'ua' => 'Bytespider'],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$initialToken,
        ], $payload)->assertStatus(202);

        // 4. 轮换 Token 后，旧 Token 立即 401，新 Token 可继续上报
        $rotateResp = $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->postJson("/api/v1/crawler-monitor/admin/servers/{$serverId}/rotate-token")
            ->assertOk();
        $rotatedToken = (string) $rotateResp->json('data.ingest_token');
        $this->assertNotSame($initialToken, $rotatedToken);

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$initialToken,
        ], $payload)->assertUnauthorized();

        $this->call('POST', '/api/v1/crawler-telemetry/ingest', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$rotatedToken,
        ], $payload)->assertStatus(202);

        // 5. 内部总控概览与未归属脏域名列表核验
        $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->getJson('/api/v1/crawler-monitor/admin/overview?period=7d')
            ->assertOk()
            ->assertJsonPath('data.fleet.servers_total', 1)
            ->assertJsonPath('data.fleet.servers_online', 1)
            ->assertJsonPath('data.fleet.unmatched_hits', 2)
            ->assertJsonPath('data.summary.total_requests', 2);

        $this->withHeader('Authorization', 'Bearer '.$manageToken)
            ->getJson('/api/v1/crawler-monitor/admin/unmatched-hosts?period=7d')
            ->assertOk()
            ->assertJsonPath('data.items.0.host', 'rogue.unknown-host.test')
            ->assertJsonPath('data.items.0.request_count', 2);
    }
}
