<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 站点按日、爬虫名称与意图预聚合统计表（长期留存）。
 */
class CrawlerDailyStat extends Model
{
    protected $table = 'crawler_daily_stats';

    /** @var list<string> */
    protected $fillable = [
        'monitored_site_id',
        'stat_date',
        'bot_name',
        'bot_category',
        'request_count',
        'bytes_sent_total',
        'request_time_ms_total',
        'status_2xx_count',
        'status_3xx_count',
        'status_4xx_count',
        'status_5xx_count',
        'robots_txt_hits',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monitored_site_id' => 'integer',
            'stat_date' => 'date:Y-m-d',
            'request_count' => 'integer',
            'bytes_sent_total' => 'integer',
            'request_time_ms_total' => 'integer',
            'status_2xx_count' => 'integer',
            'status_3xx_count' => 'integer',
            'status_4xx_count' => 'integer',
            'status_5xx_count' => 'integer',
            'robots_txt_hits' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CrawlerMonitoredSite, $this>
     */
    public function monitoredSite(): BelongsTo
    {
        return $this->belongsTo(CrawlerMonitoredSite::class, 'monitored_site_id');
    }
}
