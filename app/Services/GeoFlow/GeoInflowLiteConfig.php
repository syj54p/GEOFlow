<?php

declare(strict_types=1);

namespace App\Services\GeoFlow;

use App\Models\SiteSetting;
use App\Support\Site\SiteSettingsBag;
use Illuminate\Support\Facades\Schema;

/**
 * GEOInflow Lite 整合配置解析与持久化。
 *
 * 优先级：后台 SiteSetting 保存值 > config/geoflow.php (.env) 默认值。
 */
final class GeoInflowLiteConfig
{
    public const KEY_ENABLED = 'geoinflow_lite_enabled';
    public const KEY_BASE_URL = 'geoinflow_lite_base_url';
    public const KEY_INTERNAL_URL = 'geoinflow_lite_internal_url';
    public const KEY_SITE_ID = 'geoinflow_lite_site_id';
    public const KEY_REPORT_TOKEN = 'geoinflow_lite_report_token';
    public const KEY_INJECT_TRACKER = 'geoinflow_lite_inject_tracker';

    /**
     * @return array{
     *     enabled: bool,
     *     base_url: string,
     *     internal_url: string,
     *     site_id: string,
     *     report_token: string,
     *     has_report_token: bool,
     *     inject_tracker: bool,
     *     timeout_seconds: int,
     *     ai_crawl_threshold: int
     * }
     */
    public function all(): array
    {
        $defaults = (array) config('geoflow.geo_inflow.lite', []);
        $stored = $this->storedSettings();

        $enabled = array_key_exists(self::KEY_ENABLED, $stored)
            ? $this->toBool($stored[self::KEY_ENABLED])
            : (bool) ($defaults['enabled'] ?? false);

        $baseUrl = $this->normalizeBaseUrl(
            array_key_exists(self::KEY_BASE_URL, $stored)
                ? (string) $stored[self::KEY_BASE_URL]
                : (string) ($defaults['base_url'] ?? '/stats')
        );

        $internalUrl = $this->normalizeInternalUrl(
            array_key_exists(self::KEY_INTERNAL_URL, $stored)
                ? (string) $stored[self::KEY_INTERNAL_URL]
                : (string) ($defaults['internal_url'] ?? 'http://127.0.0.1:8931')
        );

        $siteId = $this->normalizeSiteId(
            array_key_exists(self::KEY_SITE_ID, $stored)
                ? (string) $stored[self::KEY_SITE_ID]
                : (string) ($defaults['site_id'] ?? '')
        );

        $reportToken = trim(
            array_key_exists(self::KEY_REPORT_TOKEN, $stored)
                ? (string) $stored[self::KEY_REPORT_TOKEN]
                : (string) ($defaults['report_token'] ?? '')
        );

        $injectTracker = array_key_exists(self::KEY_INJECT_TRACKER, $stored)
            ? $this->toBool($stored[self::KEY_INJECT_TRACKER])
            : (bool) ($defaults['inject_tracker'] ?? true);

        return [
            'enabled' => $enabled,
            'base_url' => $baseUrl,
            'internal_url' => $internalUrl,
            'site_id' => $siteId,
            'report_token' => $reportToken,
            'has_report_token' => $reportToken !== '',
            'inject_tracker' => $injectTracker,
            'timeout_seconds' => max(1, min(30, (int) ($defaults['timeout_seconds'] ?? 5))),
            'ai_crawl_threshold' => max(0, (int) ($defaults['ai_crawl_threshold'] ?? 0)),
        ];
    }

    public function isEnabled(): bool
    {
        return $this->all()['enabled'];
    }

    public function baseUrl(): string
    {
        return $this->all()['base_url'];
    }

    public function internalUrl(): string
    {
        $cfg = $this->all();
        if ($cfg['internal_url'] !== '') {
            return $cfg['internal_url'];
        }

        return preg_match('#^https?://#i', $cfg['base_url']) === 1 ? $cfg['base_url'] : '';
    }

    public function siteId(): string
    {
        return $this->all()['site_id'];
    }

    public function reportToken(): string
    {
        return $this->all()['report_token'];
    }

    public function shouldInjectTracker(): bool
    {
        $cfg = $this->all();

        return $cfg['enabled']
            && $cfg['inject_tracker']
            && $cfg['base_url'] !== ''
            && $cfg['site_id'] !== '';
    }

    public function trackerScriptTag(): string
    {
        if (! $this->shouldInjectTracker()) {
            return '';
        }

        $cfg = $this->all();
        $src = htmlspecialchars($cfg['base_url'].'/t.js?s='.rawurlencode($cfg['site_id']), ENT_QUOTES, 'UTF-8');

        return '<script defer src="'.$src.'"></script>';
    }

    public function iframeUrl(): string
    {
        $cfg = $this->all();
        if (! $cfg['enabled'] || $cfg['base_url'] === '') {
            return '';
        }

        return rtrim($cfg['base_url'], '/').'/';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(array $input): void
    {
        $current = $this->all();

        $pairs = [
            self::KEY_ENABLED => $this->toBool($input['enabled'] ?? false) ? '1' : '0',
            self::KEY_BASE_URL => $this->normalizeBaseUrl((string) ($input['base_url'] ?? '/stats')),
            self::KEY_INTERNAL_URL => $this->normalizeInternalUrl((string) ($input['internal_url'] ?? 'http://127.0.0.1:8931')),
            self::KEY_SITE_ID => $this->normalizeSiteId((string) ($input['site_id'] ?? '')),
            self::KEY_INJECT_TRACKER => $this->toBool($input['inject_tracker'] ?? false) ? '1' : '0',
        ];

        $clearToken = $this->toBool($input['clear_report_token'] ?? false);
        $incomingToken = trim((string) ($input['report_token'] ?? ''));

        if ($clearToken) {
            $pairs[self::KEY_REPORT_TOKEN] = '';
        } elseif ($incomingToken !== '') {
            $pairs[self::KEY_REPORT_TOKEN] = $incomingToken;
        } elseif ($current['report_token'] !== '') {
            $pairs[self::KEY_REPORT_TOKEN] = $current['report_token'];
        }

        foreach ($pairs as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        SiteSettingsBag::forget();
    }

    /**
     * @return array<string, string>
     */
    private function storedSettings(): array
    {
        try {
            if (! Schema::hasTable('site_settings')) {
                return [];
            }

            return SiteSettingsBag::primaryAll();
        } catch (\Throwable) {
            return [];
        }
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    private function normalizeBaseUrl(string $raw): string
    {
        $url = trim($raw);
        if ($url === '') {
            return '';
        }

        if (str_starts_with($url, '/')) {
            $clean = '/'.ltrim($url, '/');

            return rtrim($clean, '/');
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return rtrim($url, '/');
        }

        return '';
    }

    private function normalizeInternalUrl(string $raw): string
    {
        $url = trim($raw);
        if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
            return '';
        }

        return rtrim($url, '/');
    }

    private function normalizeSiteId(string $raw): string
    {
        $id = trim($raw);
        if ($id === '' || preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $id) !== 1) {
            return '';
        }

        return $id;
    }
}
