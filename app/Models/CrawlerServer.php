<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * 客户生产机采集节点资产与独立上报凭据。
 */
class CrawlerServer extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    public const ENVIRONMENTS = [
        'linux_baota',
        'windows_baota',
        'cron_fallback',
        'custom',
    ];

    protected $table = 'crawler_servers';

    /** @var list<string> */
    protected $fillable = [
        'server_code',
        'name',
        'environment',
        'ip_hint',
        'ingest_token_hash',
        'token_prefix',
        'status',
        'last_seen_at',
        'last_batch_events',
        'total_events_ingested',
        'notes',
    ];

    /** @var list<string> */
    protected $hidden = [
        'ingest_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'last_batch_events' => 'integer',
            'total_events_ingested' => 'integer',
        ];
    }

    /**
     * 生成高熵独立上报令牌及其存储哈希。
     *
     * @return array{plain_token: string, token_hash: string, token_prefix: string}
     */
    public static function generateIngestToken(): array
    {
        $plain = 'gfc_'.Str::lower(Str::random(44));

        return [
            'plain_token' => $plain,
            'token_hash' => self::hashToken($plain),
            'token_prefix' => substr($plain, 0, 12),
        ];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', trim($plainToken));
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isOnline(?int $staleMinutes = null): bool
    {
        if (! $this->isActive() || $this->last_seen_at === null) {
            return false;
        }

        $threshold = max(1, $staleMinutes ?? (int) config('geoflow.crawler_monitor.stale_server_minutes', 15));

        return $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($threshold));
    }

    /**
     * @return HasMany<CrawlerEventRaw, $this>
     */
    public function rawEvents(): HasMany
    {
        return $this->hasMany(CrawlerEventRaw::class, 'server_id');
    }
}
