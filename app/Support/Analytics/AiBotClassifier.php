<?php

declare(strict_types=1);

namespace App\Support\Analytics;

/**
 * AI 爬虫规范名称与抓取意图统一分类器。
 *
 * 与客户机 Nginx map 字典保持一致，同时在服务端进行二次校验与兜底识别，
 * 防止端侧配置老旧或传入非法分类标签。
 */
final class AiBotClassifier
{
    public const CATEGORY_TRAINING = 'training';

    public const CATEGORY_SEARCH_INDEX = 'search_index';

    public const CATEGORY_LIVE_RAG_FETCH = 'live_rag_fetch';

    public const CATEGORY_SCRAPER_TOOL = 'scraper_tool';

    public const CATEGORY_MIXED = 'mixed';

    public const CATEGORY_OTHER_AI = 'other_ai';

    /** @var list<string> */
    public const VALID_CATEGORIES = [
        self::CATEGORY_TRAINING,
        self::CATEGORY_SEARCH_INDEX,
        self::CATEGORY_LIVE_RAG_FETCH,
        self::CATEGORY_SCRAPER_TOOL,
        self::CATEGORY_MIXED,
        self::CATEGORY_OTHER_AI,
    ];

    /**
     * 按匹配优先级排序（更具体的子串靠前，例如 ChatGPT-User 优先于 ChatGPT）。
     *
     * @var list<array{needle: string, bot: string, category: string}>
     */
    private const RULES = [
        ['needle' => 'oai-searchbot', 'bot' => 'OAI-SearchBot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'chatgpt-user', 'bot' => 'ChatGPT-User', 'category' => self::CATEGORY_LIVE_RAG_FETCH],
        ['needle' => 'gptbot', 'bot' => 'GPTBot', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'claude-searchbot', 'bot' => 'Claude-SearchBot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'claude-user', 'bot' => 'Claude-User', 'category' => self::CATEGORY_LIVE_RAG_FETCH],
        ['needle' => 'claudebot', 'bot' => 'ClaudeBot', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'anthropic-ai', 'bot' => 'Anthropic-AI', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'perplexity-user', 'bot' => 'Perplexity-User', 'category' => self::CATEGORY_LIVE_RAG_FETCH],
        ['needle' => 'perplexitybot', 'bot' => 'PerplexityBot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'meta-externalagent', 'bot' => 'Meta-ExternalAgent', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'meta-externalfetcher', 'bot' => 'Meta-ExternalFetcher', 'category' => self::CATEGORY_LIVE_RAG_FETCH],
        ['needle' => 'google-extended', 'bot' => 'Google-Extended', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'googleother', 'bot' => 'GoogleOther', 'category' => self::CATEGORY_MIXED],
        ['needle' => 'applebot-extended', 'bot' => 'Applebot-Extended', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'ccbot', 'bot' => 'CCBot', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'bytespider', 'bot' => 'Bytespider', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'petalbot', 'bot' => 'PetalBot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'amazonbot', 'bot' => 'Amazonbot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'mistralai-user', 'bot' => 'MistralAI-User', 'category' => self::CATEGORY_LIVE_RAG_FETCH],
        ['needle' => 'cohere-ai', 'bot' => 'Cohere-AI', 'category' => self::CATEGORY_TRAINING],
        ['needle' => 'youbot', 'bot' => 'YouBot', 'category' => self::CATEGORY_SEARCH_INDEX],
        ['needle' => 'diffbot', 'bot' => 'Diffbot', 'category' => self::CATEGORY_SCRAPER_TOOL],
        ['needle' => 'firecrawl', 'bot' => 'Firecrawl', 'category' => self::CATEGORY_SCRAPER_TOOL],
        ['needle' => 'crawl4ai', 'bot' => 'Crawl4AI', 'category' => self::CATEGORY_SCRAPER_TOOL],
    ];

    /**
     * 根据原始 User-Agent 与端侧上报的 bot/category 计算服务端权威分类。
     *
     * @return array{bot_name: string, bot_category: string}|null
     */
    public static function resolve(?string $userAgent, ?string $reportedBot = null, ?string $reportedCategory = null): ?array
    {
        $uaLower = mb_strtolower(trim((string) $userAgent));
        if ($uaLower !== '') {
            foreach (self::RULES as $rule) {
                if (str_contains($uaLower, $rule['needle'])) {
                    return [
                        'bot_name' => $rule['bot'],
                        'bot_category' => $rule['category'],
                    ];
                }
            }
        }

        $reportedBotTrimmed = trim((string) $reportedBot);
        if ($reportedBotTrimmed !== '') {
            $botLower = mb_strtolower($reportedBotTrimmed);
            foreach (self::RULES as $rule) {
                if ($botLower === mb_strtolower($rule['bot']) || str_contains($botLower, $rule['needle'])) {
                    return [
                        'bot_name' => $rule['bot'],
                        'bot_category' => $rule['category'],
                    ];
                }
            }

            $category = self::normalizeCategory($reportedCategory);

            return [
                'bot_name' => mb_substr($reportedBotTrimmed, 0, 64),
                'bot_category' => $category,
            ];
        }

        if ($uaLower !== '' && TrafficClassifier::classify($userAgent) === TrafficClassifier::AI_BOT) {
            return [
                'bot_name' => 'Unknown-AI-Bot',
                'bot_category' => self::CATEGORY_OTHER_AI,
            ];
        }

        return null;
    }

    public static function normalizeCategory(?string $category): string
    {
        $normalized = mb_strtolower(trim((string) $category));

        return in_array($normalized, self::VALID_CATEGORIES, true)
            ? $normalized
            : self::CATEGORY_OTHER_AI;
    }

    /**
     * @return list<array{needle: string, bot: string, category: string}>
     */
    public static function rules(): array
    {
        return self::RULES;
    }
}
