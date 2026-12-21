<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GeoFlow\CrawlerMonitor\CrawlerMonitorQueryService;
use App\Support\AdminWeb;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 全网 AI 爬虫遥测监管后台：运营者的只读汇总视图。
 *
 * 聚合口径全部来自 CrawlerMonitorQueryService，控制器只做参数解析与视图装配，不另写 SQL。
 */
class CrawlerMonitorAdminController extends Controller
{
    public function __construct(private readonly CrawlerMonitorQueryService $queries) {}

    public function index(Request $request): View
    {
        $range = $this->range($request);
        $monitoredSiteId = $this->monitoredSiteId($request);

        return view('admin.crawler-monitor.index', [
            'pageTitle' => __('admin.crawler_monitor.page_title'),
            'activeMenu' => 'crawler_monitor',
            'adminSiteName' => AdminWeb::siteName(),
            'range' => $range,
            'period' => trim((string) $request->query('period', '')),
            'dateFrom' => trim((string) $request->query('date_from', '')),
            'dateTo' => trim((string) $request->query('date_to', '')),
            'monitoredSiteId' => $monitoredSiteId,
            'sites' => $this->queries->monitoredSiteDirectory(),
            'overview' => $this->queries->getGlobalOverview($range, $monitoredSiteId),
            'staleMinutes' => max(1, (int) config('geoflow.crawler_monitor.stale_server_minutes', 15)),
        ]);
    }

    public function unmatched(Request $request): View
    {
        $range = $this->range($request);
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        return view('admin.crawler-monitor.unmatched', [
            'pageTitle' => __('admin.crawler_monitor.unmatched_title'),
            'activeMenu' => 'crawler_monitor',
            'adminSiteName' => AdminWeb::siteName(),
            'range' => $range,
            'period' => trim((string) $request->query('period', '')),
            'dateFrom' => trim((string) $request->query('date_from', '')),
            'dateTo' => trim((string) $request->query('date_to', '')),
            'limit' => $limit,
            'summary' => $this->queries->unmatchedSummary($range),
            'hosts' => $this->queries->getUnmatchedHosts($range, $limit),
            'serverNames' => $this->queries->serverDirectory(),
            'registeredDomains' => $this->queries->registeredDomainDirectory(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $range = $this->range($request);
        $monitoredSiteId = $this->monitoredSiteId($request);
        $trend = $this->queries->getGlobalOverview($range, $monitoredSiteId)['daily_trend'];
        $columns = ['date', 'total', 'live_rag_fetch', 'search_index', 'training', 'scraper_tool', 'mixed', 'other_ai', 'bytes', 'errors'];
        $filename = sprintf('crawler-monitor-daily-%s-%s%s.csv', $range['date_from'], $range['date_to'], $monitoredSiteId !== null ? '-site-'.$monitoredSiteId : '');

        return response()->streamDownload(function () use ($trend, $columns): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, $columns, ',', '"', '');
            foreach ($trend as $day) {
                fputcsv($stream, array_map(static fn (string $column) => $day[$column] ?? 0, $columns), ',', '"', '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{period: string, date_from: string, date_to: string, days: int}
     */
    private function range(Request $request): array
    {
        return $this->queries->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
    }

    private function monitoredSiteId(Request $request): ?int
    {
        $raw = $request->query('monitored_site_id');
        if (! is_numeric($raw) || (int) $raw <= 0) {
            return null;
        }

        return (int) $raw;
    }
}
