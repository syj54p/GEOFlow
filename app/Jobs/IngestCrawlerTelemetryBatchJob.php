<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\GeoFlow\CrawlerMonitor\CrawlerIngestService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 异步入库与预聚合客户生产机上报的 AI 爬虫批次。
 */
final class IngestCrawlerTelemetryBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  list<array<string, mixed>>  $events
     */
    public function __construct(
        public readonly int $serverId,
        public readonly array $events,
    ) {
        $queue = trim((string) config('geoflow.crawler_monitor.queue', 'crawler-ingest'));
        $this->onQueue($queue !== '' ? $queue : 'crawler-ingest');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function handle(CrawlerIngestService $ingestService): void
    {
        $ingestService->processBatch($this->serverId, $this->events);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('IngestCrawlerTelemetryBatchJob failed', [
            'server_id' => $this->serverId,
            'event_count' => count($this->events),
            'error' => $exception?->getMessage(),
        ]);
    }
}
