<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\CrawlerMonitor;

use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use App\Support\Analytics\AiBotClassifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 外部客户机 AI 爬虫遥测批次入库与原子预聚合服务。
 *
 * 职责：
 * 1. 基于 crawler_monitored_sites 构建域名路由表（兼容主域名与多别名）。
 * 2. 将批次事件按 host 自动归属客户站点；未登记域名或 IP 直扫进入 is_unmatched 隔离桶。
 * 3. 在内存中先按 (monitored_site_id, stat_date, bot_name, bot_category) 与 (monitored_site_id, stat_date, path_hash) 合并增量，
 *    再通过原子 UPSERT 累加写入预聚合表，大幅降低高并发爬取对主库的写放大。
 */
final class CrawlerIngestService
{
    /**
     * 处理单个服务端上报批次。
     *
     * @param  list<array<string, mixed>>  $events
     * @return array{ingested: int, matched: int, unmatched: int, skipped: int}
     */
    public function processBatch(int $serverId, array $events): array
    {
        if ($events === []) {
            return ['ingested' => 0, 'matched' => 0, 'unmatched' => 0, 'skipped' => 0];
        }

        $server = CrawlerServer::query()->whereKey($serverId)->first();
        if (! $server instanceof CrawlerServer || ! $server->isActive()) {
            return ['ingested' => 0, 'matched' => 0, 'unmatched' => 0, 'skipped' => count($events)];
        }

        $domainMap = $this->buildDomainRouteMap();
        $now = now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $rawRows = [];
        /** @var array<string, array<string, mixed>> $dailyAgg */
        $dailyAgg = [];
        /** @var array<string, array<string, mixed>> $topUrlAgg */
        $topUrlAgg = [];

        $matchedCount = 0;
        $unmatchedCount = 0;
        $skippedCount = 0;

        foreach ($events as $item) {
            if (! is_array($item)) {
                $skippedCount++;

                continue;
            }

            $host = DomainNormalizer::normalizeHost(isset($item['host']) ? (string) $item['host'] : null);
            if ($host === null) {
                $skippedCount++;

                continue;
            }

            $ua = isset($item['ua']) ? trim((string) $item['ua']) : (isset($item['user_agent']) ? trim((string) $item['user_agent']) : '');
            $reportedBot = isset($item['bot']) ? (string) $item['bot'] : (isset($item['bot_name']) ? (string) $item['bot_name'] : null);
            $reportedCategory = isset($item['category']) ? (string) $item['category'] : (isset($item['bot_category']) ? (string) $item['bot_category'] : null);

            $botInfo = AiBotClassifier::resolve($ua, $reportedBot, $reportedCategory);
            if ($botInfo === null) {
                $skippedCount++;

                continue;
            }

            $eventAt = $this->parseEventTime($item['time'] ?? $item['event_at'] ?? null, $now);
            $statDate = $eventAt->copy()->setTimezone((string) config('app.timezone', 'UTC'))->format('Y-m-d');
            $eventAtStr = $eventAt->format('Y-m-d H:i:s');

            $siteRoute = $domainMap[$host] ?? null;
            $monitoredSiteId = $siteRoute['id'] ?? null;
            $stripQuery = $siteRoute['strip_query_params'] ?? true;
            $isUnmatched = $monitoredSiteId === null;

            $rawUri = isset($item['uri']) ? (string) $item['uri'] : (isset($item['path']) ? (string) $item['path'] : '/');
            $pathClean = DomainNormalizer::cleanPath($rawUri, $stripQuery);
            $pathHash = hash('sha256', $pathClean);

            $statusCode = $this->clampInt($item['status'] ?? $item['status_code'] ?? 200, 100, 599, 200);
            $bytesSent = $this->clampInt($item['bytes'] ?? $item['bytes_sent'] ?? 0, 0, PHP_INT_MAX, 0);
            $requestTimeMs = $this->parseRequestTimeMs($item);

            $method = strtoupper(trim((string) ($item['method'] ?? 'GET')));
            if ($method === '' || strlen($method) > 16) {
                $method = 'GET';
            }

            $ip = mb_substr(trim((string) ($item['ip'] ?? '')), 0, 64);
            $serverName = isset($item['server_name']) ? mb_substr(trim((string) $item['server_name']), 0, 255) : null;
            $uaTrimmed = $ua !== '' ? mb_substr($ua, 0, 512) : null;
            $uaHash = hash('sha256', $ua);

            $rawRows[] = [
                'server_id' => $server->id,
                'monitored_site_id' => $monitoredSiteId,
                'event_at' => $eventAtStr,
                'stat_date' => $statDate,
                'host' => $host,
                'server_name' => $serverName !== '' ? $serverName : null,
                'ip' => $ip,
                'bot_name' => $botInfo['bot_name'],
                'bot_category' => $botInfo['bot_category'],
                'method' => $method,
                'path_clean' => $pathClean,
                'path_hash' => $pathHash,
                'status_code' => $statusCode,
                'bytes_sent' => $bytesSent,
                'request_time_ms' => $requestTimeMs,
                'user_agent' => $uaTrimmed,
                'ua_hash' => $uaHash,
                'is_unmatched' => $isUnmatched,
                'created_at' => $nowStr,
            ];

            if ($isUnmatched) {
                $unmatchedCount++;

                continue;
            }

            $matchedCount++;

            $s2xx = ($statusCode >= 200 && $statusCode < 300) ? 1 : 0;
            $s3xx = ($statusCode >= 300 && $statusCode < 400) ? 1 : 0;
            $s4xx = ($statusCode >= 400 && $statusCode < 500) ? 1 : 0;
            $s5xx = ($statusCode >= 500 && $statusCode < 600) ? 1 : 0;
            $isRobotsTxt = strtolower(explode('?', $pathClean, 2)[0]) === '/robots.txt' ? 1 : 0;

            $dailyKey = $monitoredSiteId.'|'.$statDate.'|'.$botInfo['bot_name'].'|'.$botInfo['bot_category'];
            if (! isset($dailyAgg[$dailyKey])) {
                $dailyAgg[$dailyKey] = [
                    'monitored_site_id' => $monitoredSiteId,
                    'stat_date' => $statDate,
                    'bot_name' => $botInfo['bot_name'],
                    'bot_category' => $botInfo['bot_category'],
                    'request_count' => 0,
                    'bytes_sent_total' => 0,
                    'request_time_ms_total' => 0,
                    'status_2xx_count' => 0,
                    'status_3xx_count' => 0,
                    'status_4xx_count' => 0,
                    'status_5xx_count' => 0,
                    'robots_txt_hits' => 0,
                ];
            }
            $dailyAgg[$dailyKey]['request_count']++;
            $dailyAgg[$dailyKey]['bytes_sent_total'] += $bytesSent;
            $dailyAgg[$dailyKey]['request_time_ms_total'] += $requestTimeMs;
            $dailyAgg[$dailyKey]['status_2xx_count'] += $s2xx;
            $dailyAgg[$dailyKey]['status_3xx_count'] += $s3xx;
            $dailyAgg[$dailyKey]['status_4xx_count'] += $s4xx;
            $dailyAgg[$dailyKey]['status_5xx_count'] += $s5xx;
            $dailyAgg[$dailyKey]['robots_txt_hits'] += $isRobotsTxt;

            $urlKey = $monitoredSiteId.'|'.$statDate.'|'.$pathHash;
            if (! isset($topUrlAgg[$urlKey])) {
                $topUrlAgg[$urlKey] = [
                    'monitored_site_id' => $monitoredSiteId,
                    'stat_date' => $statDate,
                    'path_hash' => $pathHash,
                    'path_clean' => $pathClean,
                    'request_count' => 0,
                    'live_rag_count' => 0,
                    'search_index_count' => 0,
                    'training_count' => 0,
                    'bytes_sent_total' => 0,
                    'error_count' => 0,
                    'last_bot_name' => $botInfo['bot_name'],
                    'last_seen_at' => $eventAtStr,
                ];
            }
            $topUrlAgg[$urlKey]['request_count']++;
            if ($botInfo['bot_category'] === AiBotClassifier::CATEGORY_LIVE_RAG_FETCH) {
                $topUrlAgg[$urlKey]['live_rag_count']++;
            } elseif ($botInfo['bot_category'] === AiBotClassifier::CATEGORY_SEARCH_INDEX) {
                $topUrlAgg[$urlKey]['search_index_count']++;
            } elseif ($botInfo['bot_category'] === AiBotClassifier::CATEGORY_TRAINING) {
                $topUrlAgg[$urlKey]['training_count']++;
            }
            $topUrlAgg[$urlKey]['bytes_sent_total'] += $bytesSent;
            if ($statusCode >= 400) {
                $topUrlAgg[$urlKey]['error_count']++;
            }
            if ($eventAtStr >= $topUrlAgg[$urlKey]['last_seen_at']) {
                $topUrlAgg[$urlKey]['last_seen_at'] = $eventAtStr;
                $topUrlAgg[$urlKey]['last_bot_name'] = $botInfo['bot_name'];
            }
        }

        $ingestedTotal = count($rawRows);

        DB::transaction(function () use ($server, $rawRows, $dailyAgg, $topUrlAgg, $ingestedTotal, $nowStr): void {
            foreach (array_chunk($rawRows, 250) as $chunk) {
                DB::table('crawler_events_raw')->insert($chunk);
            }

            foreach ($dailyAgg as $row) {
                $this->upsertDailyStat($row, $nowStr);
            }

            foreach ($topUrlAgg as $row) {
                $this->upsertDailyTopUrl($row, $nowStr);
            }

            DB::table('crawler_servers')
                ->where('id', $server->id)
                ->update([
                    'last_seen_at' => $nowStr,
                    'last_batch_events' => $ingestedTotal,
                    'total_events_ingested' => DB::raw('total_events_ingested + '.(int) $ingestedTotal),
                    'updated_at' => $nowStr,
                ]);
        }, 3);

        return [
            'ingested' => $ingestedTotal,
            'matched' => $matchedCount,
            'unmatched' => $unmatchedCount,
            'skipped' => $skippedCount,
        ];
    }

    /**
     * @return array<string, array{id: int, strip_query_params: bool}>
     */
    private function buildDomainRouteMap(): array
    {
        $map = [];
        $sites = CrawlerMonitoredSite::query()
            ->where('status', CrawlerMonitoredSite::STATUS_ACTIVE)
            ->get(['id', 'primary_domain', 'domain_aliases', 'strip_query_params']);

        foreach ($sites as $site) {
            foreach ($site->allNormalizedDomains() as $domain) {
                $map[$domain] = [
                    'id' => (int) $site->id,
                    'strip_query_params' => (bool) $site->strip_query_params,
                ];
            }
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function upsertDailyStat(array $row, string $nowStr): void
    {
        $driver = DB::connection()->getDriverName();
        $bindings = [
            $row['monitored_site_id'],
            $row['stat_date'],
            $row['bot_name'],
            $row['bot_category'],
            $row['request_count'],
            $row['bytes_sent_total'],
            $row['request_time_ms_total'],
            $row['status_2xx_count'],
            $row['status_3xx_count'],
            $row['status_4xx_count'],
            $row['status_5xx_count'],
            $row['robots_txt_hits'],
            $nowStr,
            $nowStr,
        ];

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                'INSERT INTO crawler_daily_stats (monitored_site_id, stat_date, bot_name, bot_category, request_count, bytes_sent_total, request_time_ms_total, status_2xx_count, status_3xx_count, status_4xx_count, status_5xx_count, robots_txt_hits, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    request_count = request_count + VALUES(request_count),
                    bytes_sent_total = bytes_sent_total + VALUES(bytes_sent_total),
                    request_time_ms_total = request_time_ms_total + VALUES(request_time_ms_total),
                    status_2xx_count = status_2xx_count + VALUES(status_2xx_count),
                    status_3xx_count = status_3xx_count + VALUES(status_3xx_count),
                    status_4xx_count = status_4xx_count + VALUES(status_4xx_count),
                    status_5xx_count = status_5xx_count + VALUES(status_5xx_count),
                    robots_txt_hits = robots_txt_hits + VALUES(robots_txt_hits),
                    updated_at = VALUES(updated_at)',
                $bindings
            );

            return;
        }

        // PostgreSQL 与 SQLite 3.24+ 均原生支持 ON CONFLICT (...) DO UPDATE
        DB::statement(
            'INSERT INTO crawler_daily_stats (monitored_site_id, stat_date, bot_name, bot_category, request_count, bytes_sent_total, request_time_ms_total, status_2xx_count, status_3xx_count, status_4xx_count, status_5xx_count, robots_txt_hits, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (monitored_site_id, stat_date, bot_name, bot_category)
             DO UPDATE SET
                request_count = crawler_daily_stats.request_count + excluded.request_count,
                bytes_sent_total = crawler_daily_stats.bytes_sent_total + excluded.bytes_sent_total,
                request_time_ms_total = crawler_daily_stats.request_time_ms_total + excluded.request_time_ms_total,
                status_2xx_count = crawler_daily_stats.status_2xx_count + excluded.status_2xx_count,
                status_3xx_count = crawler_daily_stats.status_3xx_count + excluded.status_3xx_count,
                status_4xx_count = crawler_daily_stats.status_4xx_count + excluded.status_4xx_count,
                status_5xx_count = crawler_daily_stats.status_5xx_count + excluded.status_5xx_count,
                robots_txt_hits = crawler_daily_stats.robots_txt_hits + excluded.robots_txt_hits,
                updated_at = excluded.updated_at',
            $bindings
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function upsertDailyTopUrl(array $row, string $nowStr): void
    {
        $driver = DB::connection()->getDriverName();
        $bindings = [
            $row['monitored_site_id'],
            $row['stat_date'],
            $row['path_hash'],
            $row['path_clean'],
            $row['request_count'],
            $row['live_rag_count'],
            $row['search_index_count'],
            $row['training_count'],
            $row['bytes_sent_total'],
            $row['error_count'],
            $row['last_bot_name'],
            $row['last_seen_at'],
            $nowStr,
            $nowStr,
        ];

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                'INSERT INTO crawler_daily_top_urls (monitored_site_id, stat_date, path_hash, path_clean, request_count, live_rag_count, search_index_count, training_count, bytes_sent_total, error_count, last_bot_name, last_seen_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    request_count = request_count + VALUES(request_count),
                    live_rag_count = live_rag_count + VALUES(live_rag_count),
                    search_index_count = search_index_count + VALUES(search_index_count),
                    training_count = training_count + VALUES(training_count),
                    bytes_sent_total = bytes_sent_total + VALUES(bytes_sent_total),
                    error_count = error_count + VALUES(error_count),
                    last_bot_name = VALUES(last_bot_name),
                    last_seen_at = GREATEST(COALESCE(last_seen_at, VALUES(last_seen_at)), VALUES(last_seen_at)),
                    updated_at = VALUES(updated_at)',
                $bindings
            );

            return;
        }

        DB::statement(
            'INSERT INTO crawler_daily_top_urls (monitored_site_id, stat_date, path_hash, path_clean, request_count, live_rag_count, search_index_count, training_count, bytes_sent_total, error_count, last_bot_name, last_seen_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (monitored_site_id, stat_date, path_hash)
             DO UPDATE SET
                request_count = crawler_daily_top_urls.request_count + excluded.request_count,
                live_rag_count = crawler_daily_top_urls.live_rag_count + excluded.live_rag_count,
                search_index_count = crawler_daily_top_urls.search_index_count + excluded.search_index_count,
                training_count = crawler_daily_top_urls.training_count + excluded.training_count,
                bytes_sent_total = crawler_daily_top_urls.bytes_sent_total + excluded.bytes_sent_total,
                error_count = crawler_daily_top_urls.error_count + excluded.error_count,
                last_bot_name = excluded.last_bot_name,
                last_seen_at = CASE
                    WHEN crawler_daily_top_urls.last_seen_at IS NULL OR excluded.last_seen_at >= crawler_daily_top_urls.last_seen_at
                    THEN excluded.last_seen_at
                    ELSE crawler_daily_top_urls.last_seen_at
                END,
                updated_at = excluded.updated_at',
            $bindings
        );
    }

    private function parseEventTime(mixed $raw, Carbon $fallback): Carbon
    {
        if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
            $ts = (int) $raw;
            if ($ts > 1_000_000_000_000) {
                $ts = (int) floor($ts / 1000);
            }
            if ($ts > 946_684_800 && $ts < 4_102_444_800) {
                return Carbon::createFromTimestamp($ts, config('app.timezone', 'UTC'));
            }
        }

        if (is_string($raw) && trim($raw) !== '') {
            try {
                return Carbon::parse($raw)->setTimezone((string) config('app.timezone', 'UTC'));
            } catch (\Throwable) {
                return $fallback->copy();
            }
        }

        return $fallback->copy();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function parseRequestTimeMs(array $item): int
    {
        if (isset($item['request_time_ms']) && is_numeric($item['request_time_ms'])) {
            return $this->clampInt($item['request_time_ms'], 0, 600_000, 0);
        }

        // Nginx $request_time 为秒级浮点数（如 0.128）
        if (isset($item['rt']) && is_numeric($item['rt'])) {
            $ms = (int) round(((float) $item['rt']) * 1000);

            return max(0, min(600_000, $ms));
        }

        return 0;
    }

    private function clampInt(mixed $value, int $min, int $max, int $default): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        $parsed = (int) $value;

        return max($min, min($max, $parsed));
    }
}
