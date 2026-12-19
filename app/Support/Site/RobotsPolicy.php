<?php

namespace App\Support\Site;

final class RobotsPolicy
{
    /** @var list<string> */
    private const BLOCKED_USER_AGENTS = [
        'facebookexternalhit',
        'Facebot',
        'facebookcatalog',
    ];

    /**
     * Tier 1: 实时 AI 搜索与用户触发引用爬虫（决定 ChatGPT Search / Perplexity / Claude / AI Overviews 可见性）。
     *
     * @var list<string>
     */
    private const AI_SEARCH_USER_AGENTS = [
        'OAI-SearchBot',
        'ChatGPT-User',
        'PerplexityBot',
        'Perplexity-User',
        'Claude-SearchBot',
        'Claude-User',
        'Googlebot',
        'Bingbot',
    ];

    /**
     * Tier 2: 基础模型预训练爬虫（可按站点策略独立放行或拦截）。
     *
     * @var list<string>
     */
    private const AI_TRAINING_USER_AGENTS = [
        'GPTBot',
        'ClaudeBot',
        'Google-Extended',
        'CCBot',
        'Meta-ExternalAgent',
        'Bytespider',
        'Amazonbot',
    ];

    /** @return list<string> */
    public static function blockedPaths(): array
    {
        $adminPath = trim((string) config('geoflow.admin_base_path', '/geo_admin'), '/');

        return array_values(array_unique([
            '/'.($adminPath !== '' ? $adminPath.'/' : 'geo_admin/'),
            '/api/',
            '/app',
            '/broadcasting/',
            '/config.php',
            '/horizon/',
            '/livewire/',
            '/sanctum/',
            '/storage/',
            '/up',
            '/vendor/',
            '/_boost/',
            '/_debugbar/',
            '/search',
            '/search/',
            '/query',
            '/query/',
            '/find',
            '/find/',
            '/*?*',
            '/*.avif$',
            '/*.gif$',
            '/*.jpeg$',
            '/*.jpg$',
            '/*.png$',
            '/*.svg$',
            '/*.webp$',
        ]));
    }

    /** @return list<string> */
    public static function blockedUserAgents(): array
    {
        return self::BLOCKED_USER_AGENTS;
    }

    /** @return list<string> */
    public static function aiSearchUserAgents(): array
    {
        return self::AI_SEARCH_USER_AGENTS;
    }

    /** @return list<string> */
    public static function aiTrainingUserAgents(): array
    {
        return self::AI_TRAINING_USER_AGENTS;
    }

    /**
     * @param  array{allow_search_bots?:bool,allow_training_bots?:bool,emit_content_signal?:bool}  $aiPolicy
     */
    public static function render(
        bool $indexingAllowed,
        string $sitemapXml,
        string $sitemapText,
        array $aiPolicy = [],
    ): string {
        if (! $indexingAllowed) {
            return "User-agent: *\nDisallow: /\n";
        }

        $configured = function_exists('config') ? (array) config('geoflow.ai_crawler_policy', []) : [];
        $allowSearchBots = (bool) ($aiPolicy['allow_search_bots'] ?? $configured['allow_search_bots'] ?? true);
        $allowTrainingBots = (bool) ($aiPolicy['allow_training_bots'] ?? $configured['allow_training_bots'] ?? true);
        $emitContentSignal = (bool) ($aiPolicy['emit_content_signal'] ?? $configured['emit_content_signal'] ?? true);

        $blockedPaths = self::blockedPaths();
        $lines = [
            'User-agent: *',
            'Allow: /',
        ];
        if ($emitContentSignal) {
            $lines[] = sprintf(
                'Content-Signal: search=%s, ai-train=%s',
                $allowSearchBots ? 'yes' : 'no',
                $allowTrainingBots ? 'yes' : 'no',
            );
        }
        foreach ($blockedPaths as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        foreach (self::AI_SEARCH_USER_AGENTS as $userAgent) {
            $lines[] = '';
            $lines[] = 'User-agent: '.$userAgent;
            if ($allowSearchBots) {
                $lines[] = 'Allow: /';
                foreach ($blockedPaths as $path) {
                    $lines[] = 'Disallow: '.$path;
                }
            } else {
                $lines[] = 'Disallow: /';
            }
        }

        foreach (self::AI_TRAINING_USER_AGENTS as $userAgent) {
            $lines[] = '';
            $lines[] = 'User-agent: '.$userAgent;
            if ($allowTrainingBots) {
                $lines[] = 'Allow: /';
                foreach ($blockedPaths as $path) {
                    $lines[] = 'Disallow: '.$path;
                }
            } else {
                $lines[] = 'Disallow: /';
            }
        }

        foreach (self::blockedUserAgents() as $userAgent) {
            $lines[] = '';
            $lines[] = 'User-agent: '.$userAgent;
            $lines[] = 'Disallow: /';
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.$sitemapXml;
        $lines[] = 'Sitemap: '.$sitemapText;

        return implode("\n", $lines)."\n";
    }
}
