<?php

declare(strict_types=1);

namespace App\Services\GeoFlow;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GEOInflow Lite HTTP 客户端。
 *
 * 负责健康检查、站点概览与单页（真人 PV + AI 爬虫抓取 + AI 引荐）报表拉取。
 * 所有网络错误均安全降级为 null / ok=false，不影响 GEOFlow 主流程。
 */
final class GeoInflowLiteClient
{
    public function __construct(
        private readonly GeoInflowLiteConfig $config,
    ) {}

    public function isReady(): bool
    {
        $cfg = $this->config->all();

        return $cfg['enabled']
            && $this->config->internalUrl() !== ''
            && $cfg['site_id'] !== ''
            && $cfg['report_token'] !== '';
    }

    /**
     * @return array{ok: bool, status: int|null, latency_ms: int, error: string|null}
     */
    public function health(): array
    {
        $endpoint = $this->config->internalUrl();
        if ($endpoint === '') {
            return [
                'ok' => false,
                'status' => null,
                'latency_ms' => 0,
                'error' => '未配置有效的服务地址',
            ];
        }

        $start = microtime(true);
        try {
            $response = Http::timeout($this->config->all()['timeout_seconds'])
                ->accept('text/plain')
                ->get($endpoint.'/healthz');

            $latency = (int) round((microtime(true) - $start) * 1000);
            $ok = $response->successful() && trim($response->body()) === 'ok';

            return [
                'ok' => $ok,
                'status' => $response->status(),
                'latency_ms' => $latency,
                'error' => $ok ? null : ('健康检查返回异常状态 '.$response->status()),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => null,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 验证连通性、只读令牌有效性以及站点 ID 是否匹配。
     *
     * @return array{
     *     ok: bool,
     *     health: array{ok: bool, status: int|null, latency_ms: int, error: string|null},
     *     token_valid: bool|null,
     *     site_matched: bool|null,
     *     sites: list<array{pid: string, name: string, domain: string}>,
     *     error: string|null
     * }
     */
    public function verifyConnection(): array
    {
        $health = $this->health();
        if (! $health['ok']) {
            return [
                'ok' => false,
                'health' => $health,
                'token_valid' => null,
                'site_matched' => null,
                'sites' => [],
                'error' => $health['error'],
            ];
        }

        $cfg = $this->config->all();
        if ($cfg['report_token'] === '') {
            return [
                'ok' => true,
                'health' => $health,
                'token_valid' => null,
                'site_matched' => null,
                'sites' => [],
                'error' => null,
            ];
        }

        try {
            $response = Http::timeout($cfg['timeout_seconds'])
                ->withToken($cfg['report_token'])
                ->acceptJson()
                ->get($this->config->internalUrl().'/api/sites');

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'health' => $health,
                    'token_valid' => false,
                    'site_matched' => null,
                    'sites' => [],
                    'error' => '只读令牌校验失败（HTTP '.$response->status().'）',
                ];
            }

            $rawSites = $response->json();
            $sites = [];
            $siteMatched = $cfg['site_id'] === '' ? null : false;

            if (is_array($rawSites)) {
                foreach ($rawSites as $row) {
                    if (! is_array($row) || ! isset($row['pid'])) {
                        continue;
                    }
                    $pid = (string) $row['pid'];
                    $sites[] = [
                        'pid' => $pid,
                        'name' => (string) ($row['name'] ?? $pid),
                        'domain' => (string) ($row['domain'] ?? ''),
                    ];
                    if ($cfg['site_id'] !== '' && $pid === $cfg['site_id']) {
                        $siteMatched = true;
                    }
                }
            }

            return [
                'ok' => $siteMatched !== false,
                'health' => $health,
                'token_valid' => true,
                'site_matched' => $siteMatched,
                'sites' => $sites,
                'error' => $siteMatched === false ? ('未在 GEOInflow Lite 中找到站点 ID：'.$cfg['site_id']) : null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'health' => $health,
                'token_valid' => false,
                'site_matched' => null,
                'sites' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 拉取站点整体概览（用于闭环仪表盘展示）。
     *
     * @return array{pv: int, uv: int, ai_crawls: int, ai_referrals: int, range: string}|null
     */
    public function overview(string $range = '7d'): ?array
    {
        if (! $this->isReady()) {
            return null;
        }

        $cfg = $this->config->all();
        $cacheKey = 'geoflow:geoinflow_lite:overview:'.md5($this->config->internalUrl().'|'.$cfg['site_id'].'|'.$range);

        return Cache::remember($cacheKey, 60, function () use ($cfg, $range): ?array {
            try {
                $response = Http::timeout($cfg['timeout_seconds'])
                    ->withToken($cfg['report_token'])
                    ->acceptJson()
                    ->get($this->config->internalUrl().'/api/r/overview', [
                        'site' => $cfg['site_id'],
                        'r' => $range,
                        'c' => '0',
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $data = $response->json();
                if (! is_array($data)) {
                    return null;
                }

                $kpi = is_array($data['kpi'] ?? null) ? $data['kpi'] : [];

                return [
                    'pv' => (int) ($kpi['pv']['v'] ?? 0),
                    'uv' => (int) ($kpi['uv']['v'] ?? 0),
                    'ai_crawls' => (int) ($kpi['ai']['v'] ?? 0),
                    'ai_referrals' => (int) ($kpi['aiRef']['v'] ?? 0),
                    'range' => $range,
                ];
            } catch (Throwable $e) {
                Log::warning('GEOInflow Lite overview request failed', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    /**
     * 拉取单个文章路径在近 N 天内的真人 PV、AI 爬虫抓取次数与 AI 引荐访问量。
     *
     * @return array{pv: int, ai: int, ai_ref: int, bots: list<array{name: string, n: int}>}|null
     */
    public function pageMetrics(string $path, int $days = 7): ?array
    {
        if (! $this->isReady()) {
            return null;
        }

        $normalizedPath = '/'.ltrim(trim($path), '/');
        $days = max(1, min(90, $days));
        $from = now()->subDays($days - 1)->format('Y-m-d');
        $to = now()->format('Y-m-d');

        $cfg = $this->config->all();
        $cacheKey = 'geoflow:geoinflow_lite:page:'.md5($this->config->internalUrl().'|'.$cfg['site_id'].'|'.$normalizedPath.'|'.$from.'|'.$to);

        return Cache::remember($cacheKey, 120, function () use ($cfg, $normalizedPath, $from, $to): ?array {
            try {
                $response = Http::timeout($cfg['timeout_seconds'])
                    ->withToken($cfg['report_token'])
                    ->acceptJson()
                    ->get($this->config->internalUrl().'/api/r/page', [
                        'site' => $cfg['site_id'],
                        'path' => $normalizedPath,
                        'r' => 'custom',
                        'from' => $from,
                        'to' => $to,
                        'c' => '0',
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $data = $response->json();
                if (! is_array($data)) {
                    return null;
                }

                $bots = [];
                if (is_array($data['bots'] ?? null)) {
                    foreach ($data['bots'] as $bot) {
                        if (is_array($bot) && isset($bot['name'])) {
                            $bots[] = [
                                'name' => (string) $bot['name'],
                                'n' => (int) ($bot['n'] ?? 0),
                            ];
                        }
                    }
                }

                return [
                    'pv' => (int) ($data['pv'] ?? 0),
                    'ai' => (int) ($data['ai'] ?? 0),
                    'ai_ref' => (int) ($data['aiRef'] ?? 0),
                    'bots' => $bots,
                ];
            } catch (Throwable $e) {
                Log::warning('GEOInflow Lite page metrics request failed', [
                    'path' => $normalizedPath,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }
        });
    }
}
