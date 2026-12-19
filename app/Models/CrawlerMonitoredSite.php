<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\GeoFlow\CrawlerMonitor\DomainNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 纳管监控站点（承载域名归属路由与可选 niucloud site_id 租户映射）。
 */
class CrawlerMonitoredSite extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    protected $table = 'crawler_monitored_sites';

    /** @var list<string> */
    protected $fillable = [
        'site_id',
        'customer_name',
        'primary_domain',
        'domain_aliases',
        'strip_query_params',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'site_id' => 'integer',
            'domain_aliases' => 'array',
            'strip_query_params' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * 返回去重、归一化后的全部归属域名（主域名 + 别名）。
     *
     * @return list<string>
     */
    public function allNormalizedDomains(): array
    {
        $domains = [];
        $primary = DomainNormalizer::normalizeHost($this->primary_domain);
        if ($primary !== null) {
            $domains[] = $primary;
        }

        foreach ((array) ($this->domain_aliases ?? []) as $alias) {
            if (! is_string($alias)) {
                continue;
            }
            $normalized = DomainNormalizer::normalizeHost($alias);
            if ($normalized !== null && ! in_array($normalized, $domains, true)) {
                $domains[] = $normalized;
            }
        }

        return $domains;
    }

    /**
     * @return HasMany<CrawlerEventRaw, $this>
     */
    public function rawEvents(): HasMany
    {
        return $this->hasMany(CrawlerEventRaw::class, 'monitored_site_id');
    }

    /**
     * @return HasMany<CrawlerDailyStat, $this>
     */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(CrawlerDailyStat::class, 'monitored_site_id');
    }

    /**
     * @return HasMany<CrawlerDailyTopUrl, $this>
     */
    public function dailyTopUrls(): HasMany
    {
        return $this->hasMany(CrawlerDailyTopUrl::class, 'monitored_site_id');
    }
}
