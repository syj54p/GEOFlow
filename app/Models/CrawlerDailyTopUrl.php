<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 站点每日热点 URL 抓取预聚合表（长期留存）。
 */
class CrawlerDailyTopUrl extends Model
{
    protected $table = 'crawler_daily_top_urls';

    /** @var list<string> */
    protected $fillable = [
        'monitored_site_id',
        'stat_date',
        'path_hash',
        'path_clean',
        'request_count',
        'live_rag_count',
        'search_index_count',
        'training_count',
        'bytes_sent_total',
        'error_count',
        'last_bot_name',
        'last_seen_at',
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
            'live_rag_count' => 'integer',
            'search_index_count' => 'integer',
            'training_count' => 'integer',
            'bytes_sent_total' => 'integer',
            'error_count' => 'integer',
            'last_seen_at' => 'datetime',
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
