<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\CrawlerMonitor;

use App\Models\CrawlerServer;

/**
 * 为指定客户生产服务器生成标准化端侧部署配置包内容（Linux 宝塔 / Windows 宝塔 / Cron 降级版）。
 */
final class CrawlerDeploymentTemplateService
{
    /**
     * @return array<string, mixed>
     */
    public function buildBundle(CrawlerServer $server, ?string $plainToken = null, ?string $baseUrl = null): array
    {
        $ingestBase = rtrim($baseUrl ?? (string) config('geoflow.site_url', config('app.url', 'https://geo.example.com')), '/');
        $ingestEndpoint = $ingestBase.'/api/v1/crawler-telemetry/ingest';
        $tokenPlaceholder = $plainToken ?? '<REPLACE_WITH_SERVER_INGEST_TOKEN>';

        return [
            'server_code' => $server->server_code,
            'environment' => $server->environment,
            'ingest_endpoint' => $ingestEndpoint,
            'token_hint' => $plainToken !== null ? $plainToken : ($server->token_prefix.'*** (如需明文请轮换 Token)'),
            'nginx_include_snippet' => 'include /www/server/nginx/conf/snippets/ai_bot_include.conf;',
            'windows_nginx_include_snippet' => 'include D:/BtSoft/nginx/conf/snippets/ai_bot_include.conf;',
            'linux_baota_command' => sprintf(
                'bash install-linux-baota.sh --server-code "%s" --token "%s" --endpoint "%s"',
                $server->server_code,
                $tokenPlaceholder,
                $ingestEndpoint,
            ),
            'windows_baota_command' => sprintf(
                'powershell -ExecutionPolicy Bypass -File .\install-windows-baota.ps1 -ServerCode "%s" -Token "%s" -Endpoint "%s"',
                $server->server_code,
                $tokenPlaceholder,
                $ingestEndpoint,
            ),
            'vector_linux_toml' => $this->renderVectorToml(
                $server->server_code,
                $tokenPlaceholder,
                $ingestEndpoint,
                '/www/wwwlogs/ai_bot_all.log',
                '/var/lib/vector/geoflow-crawler',
            ),
            'vector_windows_toml' => $this->renderVectorToml(
                $server->server_code,
                $tokenPlaceholder,
                $ingestEndpoint,
                'D:/BtSoft/wwwlogs/ai_bot_all.log',
                'D:/BtSoft/vector/data',
            ),
            'cron_fallback_command' => sprintf(
                'bash push-daily-fallback.sh --server-code "%s" --token "%s" --endpoint "%s" --log-file "/www/wwwlogs/ai_bot_all.log.1"',
                $server->server_code,
                $tokenPlaceholder,
                $ingestEndpoint,
            ),
        ];
    }

    private function renderVectorToml(
        string $serverCode,
        string $token,
        string $endpoint,
        string $logPath,
        string $dataDir
    ): string {
        return <<<TOML
data_dir = "{$dataDir}"

[sources.nginx_ai_bots]
type = "file"
include = ["{$logPath}"]
read_from = "end"
ignore_older_secs = 86400

[transforms.parse_ai_bot_json]
type = "remap"
inputs = ["nginx_ai_bots"]
source = '''
  parsed, err = parse_json(.message)
  if err != null {
    abort
  }
  . = parsed
  .server_code = "{$serverCode}"
'''

[sinks.geoflow_central]
type = "http"
inputs = ["parse_ai_bot_json"]
uri = "{$endpoint}"
method = "post"
compression = "gzip"
encoding.codec = "json"
batch.max_events = 500
batch.timeout_secs = 15

[sinks.geoflow_central.request.headers]
X-Crawler-Server-Code = "{$serverCode}"

[sinks.geoflow_central.auth]
strategy = "bearer"
token = "{$token}"

[sinks.geoflow_central.buffer]
type = "disk"
max_size = 268435456
when_full = "drop_newest"
TOML;
    }
}
