<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GeoFlow\CrawlerMonitor\DomainNormalizer;
use App\Support\Analytics\AiBotClassifier;
use PHPUnit\Framework\TestCase;

class AiBotClassifierTest extends TestCase
{
    public function test_resolves_known_ai_bots_from_user_agent_with_priority(): void
    {
        $rag = AiBotClassifier::resolve('Mozilla/5.0 AppleWebKit/537.36 (compatible; ChatGPT-User/1.0)');
        $this->assertSame(['bot_name' => 'ChatGPT-User', 'bot_category' => 'live_rag_fetch'], $rag);

        $search = AiBotClassifier::resolve('OAI-SearchBot/1.0; +https://openai.com/searchbot');
        $this->assertSame(['bot_name' => 'OAI-SearchBot', 'bot_category' => 'search_index'], $search);

        $training = AiBotClassifier::resolve('Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2)');
        $this->assertSame(['bot_name' => 'GPTBot', 'bot_category' => 'training'], $training);

        $claudeRag = AiBotClassifier::resolve('Claude-User/1.0');
        $this->assertSame(['bot_name' => 'Claude-User', 'bot_category' => 'live_rag_fetch'], $claudeRag);

        $scraper = AiBotClassifier::resolve('FirecrawlAgent/1.0');
        $this->assertSame(['bot_name' => 'Firecrawl', 'bot_category' => 'scraper_tool'], $scraper);
    }

    public function test_server_dictionary_overrides_tampered_client_category(): void
    {
        $resolved = AiBotClassifier::resolve(
            'Mozilla/5.0 (compatible; GPTBot/1.2)',
            'GPTBot',
            'live_rag_fetch'
        );

        $this->assertSame('GPTBot', $resolved['bot_name']);
        $this->assertSame('training', $resolved['bot_category']);
    }

    public function test_ignores_regular_human_browser_without_reported_bot(): void
    {
        $resolved = AiBotClassifier::resolve(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36'
        );

        $this->assertNull($resolved);
    }

    public function test_domain_normalizer_handles_hosts_ports_ips_and_paths(): void
    {
        $this->assertSame('www.hnnxygdq.com', DomainNormalizer::normalizeHost('HTTPS://WWW.HNNXYGDQ.COM:443/web/'));
        $this->assertSame('example.com', DomainNormalizer::normalizeHost('Example.COM.:8080'));
        $this->assertSame('120.24.10.5', DomainNormalizer::normalizeHost('120.24.10.5:80'));
        $this->assertTrue(DomainNormalizer::isIpHost('120.24.10.5'));

        // 监控站点表禁止裸 IP 与 localhost
        $this->assertNull(DomainNormalizer::normalizeSiteDomain('120.24.10.5'));
        $this->assertNull(DomainNormalizer::normalizeSiteDomain('localhost'));
        $this->assertSame('hnnxygdq.com', DomainNormalizer::normalizeSiteDomain('HNNXYGDQ.com.'));

        // URL 清洗
        $this->assertSame('/products/switchgear', DomainNormalizer::cleanPath('/products//switchgear?utm_source=ai&spm=1#top', true));
        $this->assertSame('/products/switchgear?page=2', DomainNormalizer::cleanPath('/products/switchgear?page=2#sec', false));
        $this->assertSame('/', DomainNormalizer::cleanPath('', true));
    }
}
