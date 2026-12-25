<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\GeoFlow\GeoInflowLiteClient;
use App\Services\GeoFlow\GeoInflowLiteConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeoInflowLiteIntegrationTest extends TestCase
{
    public function test_config_generates_safe_tracker_script_and_iframe_url(): void
    {
        config()->set('geoflow.geo_inflow.lite', [
            'enabled' => true,
            'base_url' => '/stats/',
            'internal_url' => 'http://127.0.0.1:8931/',
            'site_id' => 'site_demo1',
            'report_token' => 'tok_123',
            'inject_tracker' => true,
            'timeout_seconds' => 5,
            'ai_crawl_threshold' => 0,
        ]);

        $cfg = app(GeoInflowLiteConfig::class);

        $this->assertTrue($cfg->isEnabled());
        $this->assertSame('/stats', $cfg->baseUrl());
        $this->assertSame('http://127.0.0.1:8931', $cfg->internalUrl());
        $this->assertSame('/stats/', $cfg->iframeUrl());
        $this->assertSame('<script defer src="/stats/t.js?s=site_demo1"></script>', $cfg->trackerScriptTag());
    }

    public function test_client_parses_health_overview_and_page_metrics(): void
    {
        Cache::flush();

        config()->set('geoflow.geo_inflow.lite', [
            'enabled' => true,
            'base_url' => '/stats',
            'internal_url' => 'http://127.0.0.1:8931',
            'site_id' => 'demo01',
            'report_token' => 'secret_token',
            'inject_tracker' => true,
            'timeout_seconds' => 5,
            'ai_crawl_threshold' => 0,
        ]);

        Http::fake([
            'http://127.0.0.1:8931/healthz' => Http::response('ok', 200),
            'http://127.0.0.1:8931/api/sites' => Http::response([
                ['pid' => 'demo01', 'name' => 'Demo Site', 'domain' => 'example.com'],
            ], 200),
            'http://127.0.0.1:8931/api/r/overview*' => Http::response([
                'kpi' => [
                    'pv' => ['v' => 420],
                    'uv' => ['v' => 180],
                    'ai' => ['v' => 95],
                    'aiRef' => ['v' => 24],
                ],
            ], 200),
            'http://127.0.0.1:8931/api/r/page*' => Http::response([
                'pv' => 35,
                'ai' => 12,
                'aiRef' => 4,
                'bots' => [['name' => 'GPTBot', 'n' => 8]],
            ], 200),
        ]);

        $client = app(GeoInflowLiteClient::class);

        $this->assertTrue($client->isReady());

        $verify = $client->verifyConnection();
        $this->assertTrue($verify['ok']);
        $this->assertTrue($verify['token_valid']);
        $this->assertTrue($verify['site_matched']);

        $overview = $client->overview('7d');
        $this->assertSame(['pv' => 420, 'uv' => 180, 'ai_crawls' => 95, 'ai_referrals' => 24, 'range' => '7d'], $overview);

        $page = $client->pageMetrics('/article/hello-geo', 7);
        $this->assertSame(35, $page['pv']);
        $this->assertSame(12, $page['ai']);
        $this->assertSame(4, $page['ai_ref']);
        $this->assertSame([['name' => 'GPTBot', 'n' => 8]], $page['bots']);
    }
}
