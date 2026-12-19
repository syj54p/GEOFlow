<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 滚动清理超期原始 AI 爬虫明细（保留预聚合日统计表，防止主库膨胀）。
 */
class PruneCrawlerRawEventsCommand extends Command
{
    protected $signature = 'geoflow:prune-crawler-raw-events
        {--days= : 覆盖配置中的原始明细保留天数（1-90）}
        {--chunk=5000 : 每次分批删除的最大行数}
        {--dry-run : 仅统计待清理行数，不执行物理删除}';

    protected $description = 'Prune expired crawler_events_raw rows while preserving aggregated daily stats';

    public function handle(): int
    {
        $defaultDays = (int) config('geoflow.crawler_monitor.raw_retention_days', 14);
        $daysOption = $this->option('days');
        $days = max(1, min(90, $daysOption !== null && $daysOption !== '' ? (int) $daysOption : $defaultDays));
        $chunkSize = max(100, min(50000, (int) $this->option('chunk')));
        $dryRun = (bool) $this->option('dry-run');

        $cutoffDate = now()->subDays($days)->format('Y-m-d');

        if ($dryRun) {
            $eligible = DB::table('crawler_events_raw')
                ->where('stat_date', '<', $cutoffDate)
                ->count();
            $this->info(sprintf('Dry run: %d crawler_events_raw rows older than %s (%d days) eligible for pruning.', $eligible, $cutoffDate, $days));

            return self::SUCCESS;
        }

        $totalDeleted = 0;
        do {
            $ids = DB::table('crawler_events_raw')
                ->where('stat_date', '<', $cutoffDate)
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted = DB::table('crawler_events_raw')
                ->whereIn('id', $ids->all())
                ->delete();

            $totalDeleted += $deleted;
        } while ($ids->count() === $chunkSize);

        $this->info(sprintf('Pruned %d crawler_events_raw rows older than %s (%d days).', $totalDeleted, $cutoffDate, $days));

        return self::SUCCESS;
    }
}
