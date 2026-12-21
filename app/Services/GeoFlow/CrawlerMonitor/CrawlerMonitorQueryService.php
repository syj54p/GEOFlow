<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\CrawlerMonitor;

use App\Exceptions\ApiException;
use App\Models\CrawlerDailyStat;
use App\Models\CrawlerDailyTopUrl;
use App\Models\CrawlerEventRaw;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * AI 爬虫聚合监管只读查询服务（严格区分租户隔离视图与内部运维总控视图）。
 */
final class CrawlerMonitorQueryService
{
    /**
     * 解析时间范围（支持 period=1d|7d|30d 或显式 date_from/date_to，最大跨度 90 天）。
     *
     * @return array{period: string, date_from: string, date_to: string, days: int}
     */
    public function resolveDateRange(?string $period, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $tz = (string) config('app.timezone', 'UTC');
        $today = Carbon::now($tz)->startOfDay();

        if ($dateFrom !== null && $dateTo !== null && trim($dateFrom) !== '' && trim($dateTo) !== '') {
            try {
                $from = Carbon::parse($dateFrom, $tz)->startOfDay();
                $to = Carbon::parse($dateTo, $tz)->startOfDay();
                if ($from->greaterThan($to)) {
                    [$from, $to] = [$to, $from];
                }
                $days = (int) $from->diffInDays($to) + 1;
                if ($days > 90) {
                    $from = $to->copy()->subDays(89);
                    $days = 90;
                }

                return [
                    'period' => 'custom',
                    'date_from' => $from->format('Y-m-d'),
                    'date_to' => $to->format('Y-m-d'),
                    'days' => $days,
                ];
            } catch (\Throwable) {
                // 回落到标准 period
            }
        }

        $normalized = strtolower(trim((string) ($period ?? '7d')));
        $days = match ($normalized) {
            '1d', 'today' => 1,
            '30d' => 30,
            default => 7,
        };
        $label = match ($days) {
            1 => '1d',
            30 => '30d',
            default => '7d',
        };

        $from = $today->copy()->subDays($days - 1);

        return [
            'period' => $label,
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $today->format('Y-m-d'),
            'days' => $days,
        ];
    }

    /**
     * 解析并严格校验租户拥有的监控站点 ID 列表（fail-closed）。
     *
     * @return array{site_ids: list<int>, sites: list<array<string, mixed>>}
     */
    public function resolveTenantMonitoredSites(int $tenantSiteId, ?int $requestedMonitoredSiteId = null): array
    {
        if ($tenantSiteId <= 0) {
            throw new ApiException('tenant_required', '缺少有效租户 site_id', 422);
        }

        $sites = CrawlerMonitoredSite::query()
            ->where('site_id', $tenantSiteId)
            ->orderBy('id')
            ->get(['id', 'site_id', 'customer_name', 'primary_domain', 'domain_aliases', 'status']);

        $ownedIds = $sites->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        if ($requestedMonitoredSiteId !== null) {
            if (! in_array($requestedMonitoredSiteId, $ownedIds, true)) {
                throw new ApiException('tenant_site_forbidden', '无权访问指定的监控站点', 403);
            }
            $ownedIds = [$requestedMonitoredSiteId];
            $sites = $sites->filter(static fn (CrawlerMonitoredSite $site): bool => (int) $site->id === $requestedMonitoredSiteId)->values();
        }

        return [
            'site_ids' => $ownedIds,
            'sites' => $sites->map(static fn (CrawlerMonitoredSite $site): array => [
                'id' => (int) $site->id,
                'site_id' => $site->site_id !== null ? (int) $site->site_id : null,
                'customer_name' => $site->customer_name,
                'primary_domain' => $site->primary_domain,
                'domain_aliases' => array_values((array) ($site->domain_aliases ?? [])),
                'status' => $site->status,
            ])->all(),
        ];
    }

    /**
     * 租户视角：概览 KPI + 按日意图堆叠趋势。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array<string, mixed>
     */
    public function getTenantOverview(int $tenantSiteId, array $range, ?int $requestedMonitoredSiteId = null): array
    {
        $resolved = $this->resolveTenantMonitoredSites($tenantSiteId, $requestedMonitoredSiteId);

        return array_merge(
            [
                'tenant_site_id' => $tenantSiteId,
                'sites' => $resolved['sites'],
                'range' => $range,
            ],
            $this->buildOverviewForMonitoredSites($resolved['site_ids'], $range)
        );
    }

    /**
     * 租户视角：各 AI 爬虫维度汇总列表。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array<string, mixed>
     */
    public function getTenantBots(int $tenantSiteId, array $range, ?int $requestedMonitoredSiteId = null): array
    {
        $resolved = $this->resolveTenantMonitoredSites($tenantSiteId, $requestedMonitoredSiteId);

        return [
            'tenant_site_id' => $tenantSiteId,
            'range' => $range,
            'items' => $this->queryBotsBreakdown($resolved['site_ids'], $range),
        ];
    }

    /**
     * 租户视角：热点被抓 URL 排行。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array<string, mixed>
     */
    public function getTenantTopUrls(
        int $tenantSiteId,
        array $range,
        int $limit = 30,
        ?int $requestedMonitoredSiteId = null,
        ?string $category = null
    ): array {
        $resolved = $this->resolveTenantMonitoredSites($tenantSiteId, $requestedMonitoredSiteId);

        return [
            'tenant_site_id' => $tenantSiteId,
            'range' => $range,
            'items' => $this->queryTopUrls($resolved['site_ids'], $range, $limit, $category),
        ];
    }

    /**
     * 内部运维总控：全网概览（含服务器健康度、未归属脏流量汇总与站点排行）。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array<string, mixed>
     */
    public function getGlobalOverview(array $range, ?int $monitoredSiteId = null): array
    {
        $siteIds = $monitoredSiteId !== null
            ? [$monitoredSiteId]
            : CrawlerMonitoredSite::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $overview = $this->buildOverviewForMonitoredSites($siteIds, $range);
        $bots = $this->queryBotsBreakdown($siteIds, $range);
        $topUrls = $this->queryTopUrls($siteIds, $range, 20);

        $servers = CrawlerServer::query()->orderBy('id')->get();
        $staleMinutes = max(1, (int) config('geoflow.crawler_monitor.stale_server_minutes', 15));
        $onlineServers = $servers->filter(static fn (CrawlerServer $s): bool => $s->isOnline($staleMinutes))->count();

        $unmatched = $this->unmatchedSummary($range);

        return [
            'range' => $range,
            'fleet' => [
                'servers_total' => $servers->count(),
                'servers_online' => $onlineServers,
                'servers_active' => $servers->where('status', CrawlerServer::STATUS_ACTIVE)->count(),
                'monitored_sites_total' => CrawlerMonitoredSite::query()->count(),
                'unmatched_hits' => $unmatched['hits'],
                'unmatched_hosts_count' => $unmatched['hosts'],
            ],
            'summary' => $overview['summary'],
            'categories' => $overview['categories'],
            'daily_trend' => $overview['daily_trend'],
            'bots' => $bots,
            'top_urls' => $topUrls,
        ];
    }

    /**
     * 未归属隔离桶汇总：命中总数与去重 host 数（后台告警条与列表页共用）。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array{hits: int, hosts: int}
     */
    public function unmatchedSummary(array $range): array
    {
        $hits = (int) CrawlerEventRaw::query()
            ->where('is_unmatched', true)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->count();

        $hosts = (int) CrawlerEventRaw::query()
            ->where('is_unmatched', true)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->distinct('host')
            ->count('host');

        return ['hits' => $hits, 'hosts' => $hosts];
    }

    /**
     * 内部运维总控：未归属域名与公网 IP 直扫隔离桶列表。
     *
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return list<array<string, mixed>>
     */
    public function getUnmatchedHosts(array $range, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        $rows = DB::table('crawler_events_raw')
            ->select([
                'host',
                DB::raw('COUNT(*) as request_count'),
                DB::raw('SUM(bytes_sent) as bytes_sent_total'),
                DB::raw('COUNT(DISTINCT ip) as unique_ips'),
                DB::raw('MAX(event_at) as last_seen_at'),
                DB::raw('MAX(bot_name) as sample_bot_name'),
                DB::raw('MAX(server_id) as last_server_id'),
            ])
            ->where('is_unmatched', true)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->groupBy('host')
            ->orderByDesc('request_count')
            ->limit($limit)
            ->get();

        return $rows->map(static fn (object $row): array => [
            'host' => (string) $row->host,
            'is_ip' => DomainNormalizer::isIpHost((string) $row->host),
            'request_count' => (int) $row->request_count,
            'bytes_sent_total' => (int) $row->bytes_sent_total,
            'unique_ips' => (int) $row->unique_ips,
            'sample_bot_name' => (string) ($row->sample_bot_name ?? ''),
            'last_server_id' => $row->last_server_id !== null ? (int) $row->last_server_id : null,
            'last_seen_at' => $row->last_seen_at !== null ? (string) $row->last_seen_at : null,
        ])->all();
    }

    /**
     * 被监管站点目录（后台站点筛选器与列表页共用，仅取展示所需列）。
     *
     * @return list<array<string, mixed>>
     */
    public function monitoredSiteDirectory(): array
    {
        return CrawlerMonitoredSite::query()
            ->orderBy('customer_name')
            ->orderBy('id')
            ->get(['id', 'customer_name', 'primary_domain', 'status'])
            ->map(static fn (CrawlerMonitoredSite $site): array => [
                'id' => (int) $site->id,
                'customer_name' => (string) $site->customer_name,
                'primary_domain' => (string) $site->primary_domain,
                'status' => (string) $site->status,
            ])->all();
    }

    /**
     * 采集服务器编号 → 名称字典，供未归属列表回显来源节点。
     *
     * @return array<int, string>
     */
    public function serverDirectory(): array
    {
        $directory = [];
        foreach (CrawlerServer::query()->get(['id', 'name']) as $server) {
            $directory[(int) $server->id] = (string) $server->name;
        }

        return $directory;
    }

    /**
     * 已登记域名（主域名与别名，不分状态）→ 所属站点，供未归属列表区分「待登记」与「历史残留 / 已暂停」。
     *
     * @return array<string, array{id: int, customer_name: string, status: string}>
     */
    public function registeredDomainDirectory(): array
    {
        $directory = [];
        foreach (CrawlerMonitoredSite::query()->orderBy('id')->get(['id', 'customer_name', 'primary_domain', 'domain_aliases', 'status']) as $site) {
            foreach ($site->allNormalizedDomains() as $domain) {
                $directory[$domain] ??= [
                    'id' => (int) $site->id,
                    'customer_name' => (string) $site->customer_name,
                    'status' => (string) $site->status,
                ];
            }
        }

        return $directory;
    }

    /**
     * @param  list<int>  $monitoredSiteIds
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return array<string, mixed>
     */
    private function buildOverviewForMonitoredSites(array $monitoredSiteIds, array $range): array
    {
        $emptySummary = [
            'total_requests' => 0,
            'live_rag_requests' => 0,
            'search_index_requests' => 0,
            'training_requests' => 0,
            'scraper_tool_requests' => 0,
            'total_bytes' => 0,
            'avg_request_time_ms' => 0,
            'status_2xx' => 0,
            'status_3xx' => 0,
            'status_4xx' => 0,
            'status_5xx' => 0,
            'error_rate_percent' => 0.0,
            'robots_txt_hits' => 0,
            'unique_bots' => 0,
        ];

        $dailyBuckets = $this->initDailyTrendBuckets($range['date_from'], $range['date_to']);

        if ($monitoredSiteIds === []) {
            return [
                'summary' => $emptySummary,
                'categories' => [],
                'daily_trend' => array_values($dailyBuckets),
            ];
        }

        $rows = CrawlerDailyStat::query()
            ->whereIn('monitored_site_id', $monitoredSiteIds)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->get();

        $totalRequests = 0;
        $totalBytes = 0;
        $totalRtMs = 0;
        $s2xx = 0;
        $s3xx = 0;
        $s4xx = 0;
        $s5xx = 0;
        $robotsHits = 0;
        /** @var array<string, int> $categoryCounts */
        $categoryCounts = [];
        /** @var array<string, true> $uniqueBots */
        $uniqueBots = [];

        foreach ($rows as $row) {
            $req = (int) $row->request_count;
            $bytes = (int) $row->bytes_sent_total;
            $rt = (int) $row->request_time_ms_total;
            $cat = (string) $row->bot_category;
            $dateKey = $row->stat_date instanceof Carbon
                ? $row->stat_date->format('Y-m-d')
                : substr((string) $row->stat_date, 0, 10);

            $totalRequests += $req;
            $totalBytes += $bytes;
            $totalRtMs += $rt;
            $s2xx += (int) $row->status_2xx_count;
            $s3xx += (int) $row->status_3xx_count;
            $s4xx += (int) $row->status_4xx_count;
            $s5xx += (int) $row->status_5xx_count;
            $robotsHits += (int) $row->robots_txt_hits;
            $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + $req;
            $uniqueBots[(string) $row->bot_name] = true;

            if (isset($dailyBuckets[$dateKey])) {
                $dailyBuckets[$dateKey]['total'] += $req;
                $dailyBuckets[$dateKey]['bytes'] += $bytes;
                $dailyBuckets[$dateKey]['errors'] += (int) $row->status_4xx_count + (int) $row->status_5xx_count;
                if (isset($dailyBuckets[$dateKey][$cat])) {
                    $dailyBuckets[$dateKey][$cat] += $req;
                } else {
                    $dailyBuckets[$dateKey]['other_ai'] += $req;
                }
            }
        }

        $errorTotal = $s4xx + $s5xx;

        $summary = [
            'total_requests' => $totalRequests,
            'live_rag_requests' => $categoryCounts['live_rag_fetch'] ?? 0,
            'search_index_requests' => $categoryCounts['search_index'] ?? 0,
            'training_requests' => $categoryCounts['training'] ?? 0,
            'scraper_tool_requests' => $categoryCounts['scraper_tool'] ?? 0,
            'total_bytes' => $totalBytes,
            'avg_request_time_ms' => $totalRequests > 0 ? (int) round($totalRtMs / $totalRequests) : 0,
            'status_2xx' => $s2xx,
            'status_3xx' => $s3xx,
            'status_4xx' => $s4xx,
            'status_5xx' => $s5xx,
            'error_rate_percent' => $totalRequests > 0 ? round(($errorTotal / $totalRequests) * 100, 2) : 0.0,
            'robots_txt_hits' => $robotsHits,
            'unique_bots' => count($uniqueBots),
        ];

        $categories = [];
        arsort($categoryCounts);
        foreach ($categoryCounts as $cat => $count) {
            $categories[] = [
                'category' => $cat,
                'request_count' => $count,
                'share_percent' => $totalRequests > 0 ? round(($count / $totalRequests) * 100, 2) : 0.0,
            ];
        }

        return [
            'summary' => $summary,
            'categories' => $categories,
            'daily_trend' => array_values($dailyBuckets),
        ];
    }

    /**
     * @param  list<int>  $monitoredSiteIds
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return list<array<string, mixed>>
     */
    private function queryBotsBreakdown(array $monitoredSiteIds, array $range): array
    {
        if ($monitoredSiteIds === []) {
            return [];
        }

        $rows = DB::table('crawler_daily_stats')
            ->select([
                'bot_name',
                'bot_category',
                DB::raw('SUM(request_count) as request_count'),
                DB::raw('SUM(bytes_sent_total) as bytes_sent_total'),
                DB::raw('SUM(request_time_ms_total) as request_time_ms_total'),
                DB::raw('SUM(status_2xx_count) as status_2xx_count'),
                DB::raw('SUM(status_3xx_count) as status_3xx_count'),
                DB::raw('SUM(status_4xx_count) as status_4xx_count'),
                DB::raw('SUM(status_5xx_count) as status_5xx_count'),
                DB::raw('SUM(robots_txt_hits) as robots_txt_hits'),
            ])
            ->whereIn('monitored_site_id', $monitoredSiteIds)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->groupBy('bot_name', 'bot_category')
            ->orderByDesc('request_count')
            ->get();

        return $rows->map(static function (object $row): array {
            $req = (int) $row->request_count;
            $err = (int) $row->status_4xx_count + (int) $row->status_5xx_count;

            return [
                'bot_name' => (string) $row->bot_name,
                'bot_category' => (string) $row->bot_category,
                'request_count' => $req,
                'bytes_sent_total' => (int) $row->bytes_sent_total,
                'avg_request_time_ms' => $req > 0 ? (int) round(((int) $row->request_time_ms_total) / $req) : 0,
                'status_2xx_count' => (int) $row->status_2xx_count,
                'status_3xx_count' => (int) $row->status_3xx_count,
                'status_4xx_count' => (int) $row->status_4xx_count,
                'status_5xx_count' => (int) $row->status_5xx_count,
                'error_rate_percent' => $req > 0 ? round(($err / $req) * 100, 2) : 0.0,
                'robots_txt_hits' => (int) $row->robots_txt_hits,
            ];
        })->all();
    }

    /**
     * @param  list<int>  $monitoredSiteIds
     * @param  array{period: string, date_from: string, date_to: string, days: int}  $range
     * @return list<array<string, mixed>>
     */
    private function queryTopUrls(
        array $monitoredSiteIds,
        array $range,
        int $limit = 30,
        ?string $category = null
    ): array {
        if ($monitoredSiteIds === []) {
            return [];
        }

        $limit = max(1, min(100, $limit));

        $orderCol = match ($category) {
            'live_rag_fetch' => 'live_rag_count',
            'search_index' => 'search_index_count',
            'training' => 'training_count',
            default => 'request_count',
        };

        $query = CrawlerDailyTopUrl::query()
            ->select([
                'monitored_site_id',
                'path_hash',
                'path_clean',
                DB::raw('SUM(request_count) as request_count'),
                DB::raw('SUM(live_rag_count) as live_rag_count'),
                DB::raw('SUM(search_index_count) as search_index_count'),
                DB::raw('SUM(training_count) as training_count'),
                DB::raw('SUM(bytes_sent_total) as bytes_sent_total'),
                DB::raw('SUM(error_count) as error_count'),
                DB::raw('MAX(last_bot_name) as last_bot_name'),
                DB::raw('MAX(last_seen_at) as last_seen_at'),
            ])
            ->whereIn('monitored_site_id', $monitoredSiteIds)
            ->whereBetween('stat_date', [$range['date_from'], $range['date_to']])
            ->groupBy('monitored_site_id', 'path_hash', 'path_clean');

        if ($category === 'live_rag_fetch') {
            $query->havingRaw('SUM(live_rag_count) > 0');
        } elseif ($category === 'search_index') {
            $query->havingRaw('SUM(search_index_count) > 0');
        } elseif ($category === 'training') {
            $query->havingRaw('SUM(training_count) > 0');
        }

        $rows = $query->orderByDesc($orderCol)->limit($limit)->get();

        $siteDomains = CrawlerMonitoredSite::query()
            ->whereIn('id', $monitoredSiteIds)
            ->pluck('primary_domain', 'id');

        return $rows->map(static fn (CrawlerDailyTopUrl $row): array => [
            'monitored_site_id' => (int) $row->monitored_site_id,
            'primary_domain' => (string) ($siteDomains[$row->monitored_site_id] ?? ''),
            'path' => (string) $row->path_clean,
            'request_count' => (int) $row->request_count,
            'live_rag_count' => (int) $row->live_rag_count,
            'search_index_count' => (int) $row->search_index_count,
            'training_count' => (int) $row->training_count,
            'bytes_sent_total' => (int) $row->bytes_sent_total,
            'error_count' => (int) $row->error_count,
            'last_bot_name' => (string) ($row->last_bot_name ?? ''),
            'last_seen_at' => $row->last_seen_at !== null ? (string) $row->last_seen_at : null,
        ])->all();
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    private function initDailyTrendBuckets(string $dateFrom, string $dateTo): array
    {
        $buckets = [];
        $cursor = Carbon::parse($dateFrom);
        $end = Carbon::parse($dateTo);

        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'total' => 0,
                'live_rag_fetch' => 0,
                'search_index' => 0,
                'training' => 0,
                'scraper_tool' => 0,
                'mixed' => 0,
                'other_ai' => 0,
                'bytes' => 0,
                'errors' => 0,
            ];
            $cursor->addDay();
        }

        return $buckets;
    }
}
