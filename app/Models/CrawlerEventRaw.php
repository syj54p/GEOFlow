<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 外部客户机上报的原始 AI 爬虫事件明细（按天滚动清理）。
 */
class CrawlerEventRaw extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'crawler_events_raw';

    /** @var list<string> */
    protected $fillable = [
        'server_id',
        'monitored_site_id',
        'event_at',
        'stat_date',
        'host',
        'server_name',
        'ip',
        'bot_name',
        'bot_category',
        'method',
        'path_clean',
        'path_hash',
        'status_code',
        'bytes_sent',
        'request_time_ms',
        'user_agent',
        'ua_hash',
        'is_unmatched',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'monitored_site_id' => 'integer',
            'event_at' => 'datetime',
            'stat_date' => 'date:Y-m-d',
            'status_code' => 'integer',
            'bytes_sent' => 'integer',
            'request_time_ms' => 'integer',
            'is_unmatched' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CrawlerServer, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(CrawlerServer::class, 'server_id');
    }

    /**
     * @return BelongsTo<CrawlerMonitoredSite, $this>
     */
    public function monitoredSite(): BelongsTo
    {
        return $this->belongsTo(CrawlerMonitoredSite::class, 'monitored_site_id');
    }
}
