<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\CrawlerMonitor;

/**
 * 域名与 URL 路径归一化清洗工具。
 */
final class DomainNormalizer
{
    /**
     * 将任意 Host / URL 字符串归一化为小写无端口主机名；不合法则返回 null。
     */
    public static function normalizeHost(?string $raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        if (str_contains($value, '://')) {
            $parsedHost = parse_url($value, PHP_URL_HOST);
            if (! is_string($parsedHost) || $parsedHost === '') {
                return null;
            }
            $value = $parsedHost;
        } else {
            // 处理形如 [::1]:8080 或 example.com:443
            if (str_starts_with($value, '[')) {
                $closingPos = strpos($value, ']');
                if ($closingPos === false) {
                    return null;
                }
                $value = substr($value, 1, $closingPos - 1);
            } elseif (substr_count($value, ':') === 1) {
                $value = explode(':', $value, 2)[0];
            }
        }

        $value = strtolower(rtrim(trim($value), '.'));
        if ($value === '' || strlen($value) > 255) {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return $value;
        }

        if (preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    /**
     * 校验适合登记在监控站点表中的域名（禁止裸 IP 与 localhost）。
     */
    public static function normalizeSiteDomain(?string $raw): ?string
    {
        $host = self::normalizeHost($raw);
        if ($host === null) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        if ($host === 'localhost' || ! str_contains($host, '.')) {
            return null;
        }

        return $host;
    }

    public static function isIpHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * 清洗请求 URI，移除 fragment 与（可选）query 参数，合并多余斜杠并截断超长路径。
     */
    public static function cleanPath(?string $rawUri, bool $stripQuery = true, int $maxLength = 1024): string
    {
        $uri = trim((string) $rawUri);
        if ($uri === '') {
            return '/';
        }

        // 移除控制字符
        $uri = preg_replace('/[\x00-\x1F\x7F]+/', '', $uri) ?? $uri;

        // 移除 fragment (#...)
        $hashPos = strpos($uri, '#');
        if ($hashPos !== false) {
            $uri = substr($uri, 0, $hashPos);
        }

        $query = '';
        $queryPos = strpos($uri, '?');
        if ($queryPos !== false) {
            $query = substr($uri, $queryPos + 1);
            $uri = substr($uri, 0, $queryPos);
        }

        // 若传入了完整 URL，仅保留 path
        if (str_contains($uri, '://')) {
            $parsedPath = parse_url($uri, PHP_URL_PATH);
            $uri = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/';
        }

        if ($uri === '' || ! str_starts_with($uri, '/')) {
            $uri = '/'.ltrim($uri, '/');
        }

        // 合并连续斜杠
        $uri = preg_replace('#/+#', '/', $uri) ?? $uri;

        if (! $stripQuery && $query !== '') {
            $uri .= '?'.$query;
        }

        if (mb_strlen($uri) > $maxLength) {
            $uri = mb_substr($uri, 0, $maxLength);
        }

        return $uri === '' ? '/' : $uri;
    }
}
