<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\CitationVerification;

use App\Models\Article;
use App\Models\CitationVerification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 引用验证服务
 * 
 * 使用 LLM API 验证 AI 生成内容中的引用准确性和完整性
 */
class CitationVerificationService
{
    private string $llmApiUrl;
    private string $llmApiKey;
    private string $llmModel;

    public function __construct()
    {
        $this->llmApiUrl = config('geoflow.llm.api_url', 'https://api.openai.com/v1/chat/completions');
        $this->llmApiKey = config('geoflow.llm.api_key', '');
        $this->llmModel = config('geoflow.llm.model', 'gpt-4');
    }

    /**
     * 为文章创建引用验证任务
     *
     * @param int $articleId 文章 ID
     * @return Collection<int, CitationVerification>
     */
    public function createVerificationTasks(int $articleId): Collection
    {
        $article = Article::query()->find($articleId);
        if (!$article) {
            throw new \InvalidArgumentException("Article {$articleId} not found");
        }

        // 提取文章中的引用
        $citations = $this->extractCitationsFromContent($article->content ?? '');

        $verifications = collect();

        foreach ($citations as $citation) {
            $verification = CitationVerification::query()->create([
                'article_id' => $articleId,
                'citation_url' => $citation['url'],
                'citation_title' => $citation['title'] ?? null,
                'citation_context' => $citation['context'] ?? null,
                'citation_type' => $this->detectCitationType($citation['url']),
                'verification_status' => CitationVerification::STATUS_PENDING,
            ]);

            $verifications->push($verification);
        }

        Log::info('Citation verification tasks created', [
            'article_id' => $articleId,
            'count' => $verifications->count(),
        ]);

        return $verifications;
    }

    /**
     * 执行单个引用的验证
     *
     * @param int $verificationId 验证记录 ID
     * @return CitationVerification
     */
    public function verifyCitation(int $verificationId): CitationVerification
    {
        $verification = CitationVerification::query()->findOrFail($verificationId);

        // 更新状态为验证中
        $verification->update([
            'verification_status' => CitationVerification::STATUS_PROCESSING,
        ]);

        try {
            // 获取引用内容
            $citationContent = $this->fetchCitationContent($verification->citation_url);

            if (!$citationContent) {
                $verification->update([
                    'verification_status' => CitationVerification::STATUS_COMPLETED,
                    'verification_result' => CitationVerification::RESULT_UNREACHABLE,
                    'verification_score' => 0,
                    'verification_feedback' => '无法访问引用来源',
                    'verified_at' => now(),
                ]);

                return $verification->fresh();
            }

            // 使用 LLM 验证引用准确性
            $llmResult = $this->verifyWithLLM(
                $verification->citation_context ?? '',
                $citationContent,
                $verification->citation_url
            );

            $verification->update([
                'verification_status' => CitationVerification::STATUS_COMPLETED,
                'verification_result' => $llmResult['result'],
                'verification_score' => $llmResult['score'],
                'verification_feedback' => $llmResult['feedback'],
                'verification_details' => $llmResult['details'],
                'llm_model' => $this->llmModel,
                'verified_at' => now(),
            ]);

            Log::info('Citation verified', [
                'verification_id' => $verificationId,
                'result' => $llmResult['result'],
                'score' => $llmResult['score'],
            ]);

        } catch (\Exception $e) {
            Log::error('Citation verification failed', [
                'verification_id' => $verificationId,
                'error' => $e->getMessage(),
            ]);

            $verification->update([
                'verification_status' => CitationVerification::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'retry_count' => $verification->retry_count + 1,
            ]);
        }

        return $verification->fresh();
    }

    /**
     * 批量验证文章的所有引用
     *
     * @param int $articleId 文章 ID
     * @return array{total: int, accurate: int, inaccurate: int, partially_accurate: int, unreachable: int, failed: int}
     */
    public function verifyAllCitations(int $articleId): array
    {
        $verifications = CitationVerification::query()
            ->ofArticle($articleId)
            ->pending()
            ->get();

        $stats = [
            'total' => $verifications->count(),
            'accurate' => 0,
            'inaccurate' => 0,
            'partially_accurate' => 0,
            'unreachable' => 0,
            'failed' => 0,
        ];

        foreach ($verifications as $verification) {
            $this->verifyCitation($verification->id);
        }

        // 统计结果
        $completed = CitationVerification::query()
            ->ofArticle($articleId)
            ->completed()
            ->get();

        foreach ($completed as $verification) {
            if ($verification->verification_result === CitationVerification::RESULT_ACCURATE) {
                $stats['accurate']++;
            } elseif ($verification->verification_result === CitationVerification::RESULT_INACCURATE) {
                $stats['inaccurate']++;
            } elseif ($verification->verification_result === CitationVerification::RESULT_PARTIALLY_ACCURATE) {
                $stats['partially_accurate']++;
            } elseif ($verification->verification_result === CitationVerification::RESULT_UNREACHABLE) {
                $stats['unreachable']++;
            }
        }

        $stats['failed'] = CitationVerification::query()
            ->ofArticle($articleId)
            ->failed()
            ->count();

        return $stats;
    }

    /**
     * 从文章内容中提取引用
     *
     * @param string $content 文章内容
     * @return array<int, array{url: string, title: string|null, context: string|null}>
     */
    private function extractCitationsFromContent(string $content): array
    {
        $citations = [];

        // 匹配 Markdown 链接格式 [text](url)
        preg_match_all('/\[([^\]]*)\]\((https?:\/\/[^\)]+)\)/i', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $citations[] = [
                'url' => $match[2],
                'title' => $match[1] ?: null,
                'context' => $this->getContextAroundUrl($content, $match[0]),
            ];
        }

        // 匹配纯 URL
        preg_match_all('/(https?:\/\/[^\s<>"\']+)/i', $content, $urlMatches);

        foreach ($urlMatches[1] as $url) {
            // 避免重复
            $exists = collect($citations)->firstWhere('url', $url);
            if (!$exists) {
                $citations[] = [
                    'url' => $url,
                    'title' => null,
                    'context' => $this->getContextAroundUrl($content, $url),
                ];
            }
        }

        return $citations;
    }

    /**
     * 获取 URL 周围的上下文
     *
     * @param string $content 完整内容
     * @param string $url 目标 URL
     * @return string 上下文（前后各 200 字符）
     */
    private function getContextAroundUrl(string $content, string $url): string
    {
        $position = strpos($content, $url);
        if ($position === false) {
            return '';
        }

        $start = max(0, $position - 200);
        $end = min(strlen($content), $position + strlen($url) + 200);

        return substr($content, $start, $end - $start);
    }

    /**
     * 检测引用类型
     *
     * @param string $url 引用 URL
     * @return string 引用类型
     */
    private function detectCitationType(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';

        // 学术网站
        if (Str::contains($host, ['scholar.google', 'arxiv.org', 'researchgate', 'academia.edu', 'pubmed'])) {
            return CitationVerification::TYPE_ACADEMIC;
        }

        // 官方网站
        if (Str::contains($host, ['gov', 'edu', 'org']) || Str::endsWith($host, ['.gov.cn', '.edu.cn'])) {
            return CitationVerification::TYPE_OFFICIAL;
        }

        // 社交媒体
        if (Str::contains($host, ['twitter', 'facebook', 'weibo', 'zhihu', 'linkedin'])) {
            return CitationVerification::TYPE_SOCIAL_MEDIA;
        }

        return CitationVerification::TYPE_WEB;
    }

    /**
     * 获取引用页面的内容
     *
     * @param string $url 引用 URL
     * @return string|null 页面内容
     */
    private function fetchCitationContent(string $url): ?string
    {
        // SSRF 防护：校验 URL 安全性
        if (!$this->isUrlSafe($url)) {
            Log::warning('Blocked unsafe URL (SSRF protection)', ['url' => $url]);
            return null;
        }

        try {
            $response = Http::timeout(10)
                ->maxRedirects(0) // 禁止跟随重定向，防止重定向到内网地址
                ->withHeaders([
                    'User-Agent' => 'GEOFlow Citation Verifier/1.0',
                ])
                ->get($url);

            if (!$response->successful()) {
                return null;
            }

            $html = $response->body();

            // 提取正文内容（简单实现）
            $content = strip_tags($html);
            $content = preg_replace('/\s+/', ' ', $content);

            // 限制长度
            return mb_substr($content, 0, 5000);

        } catch (\Exception $e) {
            Log::warning('Failed to fetch citation content', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 校验 URL 是否安全（防止 SSRF 攻击）
     *
     * 检查项：
     * 1. 仅允许 http/https 协议
     * 2. 禁止解析到内网/回环/链路本地 IP 地址
     * 3. 禁止使用非标准端口（仅允许 80/443）
     */
    private function isUrlSafe(string $url): bool
    {
        // 1. 解析 URL 结构
        $parsed = parse_url($url);
        if (!$parsed || !isset($parsed['host'])) {
            return false;
        }

        // 2. 仅允许 http/https
        $scheme = strtolower($parsed['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        // 3. 检查端口（如果指定了非标准端口则拒绝）
        if (isset($parsed['port'])) {
            if (!in_array($parsed['port'], [80, 443], true)) {
                return false;
            }
        }

        // 4. DNS 解析并检查 IP 地址
        $host = $parsed['host'];
        $ipAddresses = $this->resolveHostToIps($host);

        if (empty($ipAddresses)) {
            // 无法解析域名，允许通过（后续 HTTP 请求会失败）
            return true;
        }

        foreach ($ipAddresses as $ip) {
            if ($this->isBlockedIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 将域名解析为 IP 地址列表
     *
     * @return string[]
     */
    private function resolveHostToIps(string $host): array
    {
        // 如果已经是 IP 地址
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        // DNS 解析
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!$records) {
            return [];
        }

        $ips = [];
        foreach ($records as $record) {
            if (isset($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_unique($ips);
    }

    /**
     * 检查 IP 地址是否在黑名单中
     *
     * 黑名单包括：
     * - 127.0.0.0/8 (回环地址)
     * - 10.0.0.0/8 (A 类私有)
     * - 172.16.0.0/12 (B 类私有)
     * - 192.168.0.0/16 (C 类私有)
     * - 169.254.0.0/16 (链路本地)
     * - ::1 (IPv6 回环)
     * - fc00::/7 (IPv6 唯一本地)
     * - fe80::/10 (IPv6 链路本地)
     * - 0.0.0.0 (未指定地址)
     */
    private function isBlockedIp(string $ip): bool
    {
        // IPv4 检查
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // 0.0.0.0
            if ($ip === '0.0.0.0') {
                return true;
            }

            // 127.0.0.0/8
            if (str_starts_with($ip, '127.')) {
                return true;
            }

            // 10.0.0.0/8
            if (str_starts_with($ip, '10.')) {
                return true;
            }

            // 172.16.0.0/12
            if (preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $ip)) {
                return true;
            }

            // 192.168.0.0/16
            if (str_starts_with($ip, '192.168.')) {
                return true;
            }

            // 169.254.0.0/16 (链路本地)
            if (str_starts_with($ip, '169.254.')) {
                return true;
            }

            return false;
        }

        // IPv6 检查
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ipLower = strtolower($ip);

            // ::1 (回环)
            if ($ipLower === '::1') {
                return true;
            }

            // fc00::/7 (唯一本地地址)
            if (str_starts_with($ipLower, 'fc') || str_starts_with($ipLower, 'fd')) {
                return true;
            }

            // fe80::/10 (链路本地)
            if (str_starts_with($ipLower, 'fe8') || str_starts_with($ipLower, 'fe9')
                || str_starts_with($ipLower, 'fea') || str_starts_with($ipLower, 'feb')) {
                return true;
            }

            return false;
        }

        // 无法识别的 IP 格式，拒绝
        return true;
    }

    /**
     * 使用 LLM 验证引用准确性
     *
     * @param string $citationContext 文章中的引用上下文
     * @param string $citationContent 引用来源的实际内容
     * @param string $citationUrl 引用 URL
     * @return array{result: string, score: int, feedback: string, details: array}
     */
    private function verifyWithLLM(string $citationContext, string $citationContent, string $citationUrl): array
    {
        $prompt = $this->buildVerificationPrompt($citationContext, $citationContent, $citationUrl);

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $this->llmApiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($this->llmApiUrl, [
                    'model' => $this->llmModel,
                    'messages' => [
                        ['role' => 'system', 'content' => '你是一个专业的引用验证助手。你的任务是验证文章中的引用是否准确地反映了引用来源的内容。'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.3,
                    'max_tokens' => 1000,
                ]);

            if (!$response->successful()) {
                throw new \Exception('LLM API request failed: ' . $response->status());
            }

            $result = $response->json();
            $content = $result['choices'][0]['message']['content'] ?? '';

            return $this->parseLLMResponse($content);

        } catch (\Exception $e) {
            Log::error('LLM verification failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'result' => CitationVerification::RESULT_INACCURATE,
                'score' => 0,
                'feedback' => 'LLM 验证失败：' . $e->getMessage(),
                'details' => [],
            ];
        }
    }

    /**
     * 构建验证 Prompt
     */
    private function buildVerificationPrompt(string $citationContext, string $citationContent, string $citationUrl): string
    {
        return <<<PROMPT
请验证以下文章中的引用是否准确地反映了引用来源的内容。

## 文章中的引用上下文
{$citationContext}

## 引用来源 URL
{$citationUrl}

## 引用来源的实际内容
{$citationContent}

## 验证要求
1. 检查文章中的引用是否准确地反映了来源内容
2. 评估引用的完整性和准确性
3. 给出验证结果和评分

## 输出格式
请以 JSON 格式输出：
{
  "result": "accurate|inaccurate|partially_accurate",
  "score": 0-100,
  "feedback": "详细的验证反馈",
  "details": {
    "accuracy": "准确性评估",
    "completeness": "完整性评估",
    "issues": ["发现的问题列表"]
  }
}
PROMPT;
    }

    /**
     * 解析 LLM 响应
     */
    private function parseLLMResponse(string $content): array
    {
        // 尝试解析 JSON
        $jsonMatch = [];
        if (preg_match('/\{.*\}/s', $content, $jsonMatch)) {
            try {
                $data = json_decode($jsonMatch[0], true);
                if ($data) {
                    return [
                        'result' => $data['result'] ?? CitationVerification::RESULT_INACCURATE,
                        'score' => (int) ($data['score'] ?? 0),
                        'feedback' => $data['feedback'] ?? '',
                        'details' => $data['details'] ?? [],
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('Failed to parse LLM JSON response', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 如果解析失败，返回默认结果
        return [
            'result' => CitationVerification::RESULT_PARTIALLY_ACCURATE,
            'score' => 50,
            'feedback' => '无法解析 LLM 响应，标记为部分准确',
            'details' => ['raw_response' => $content],
        ];
    }

    /**
     * 获取文章的引用验证统计
     *
     * @param int $articleId 文章 ID
     * @return array
     */
    public function getArticleCitationStats(int $articleId): array
    {
        $verifications = CitationVerification::query()
            ->ofArticle($articleId)
            ->get();

        return [
            'total' => $verifications->count(),
            'pending' => $verifications->where('verification_status', CitationVerification::STATUS_PENDING)->count(),
            'processing' => $verifications->where('verification_status', CitationVerification::STATUS_PROCESSING)->count(),
            'completed' => $verifications->where('verification_status', CitationVerification::STATUS_COMPLETED)->count(),
            'failed' => $verifications->where('verification_status', CitationVerification::STATUS_FAILED)->count(),
            'accurate' => $verifications->where('verification_result', CitationVerification::RESULT_ACCURATE)->count(),
            'inaccurate' => $verifications->where('verification_result', CitationVerification::RESULT_INACCURATE)->count(),
            'partially_accurate' => $verifications->where('verification_result', CitationVerification::RESULT_PARTIALLY_ACCURATE)->count(),
            'unreachable' => $verifications->where('verification_result', CitationVerification::RESULT_UNREACHABLE)->count(),
            'average_score' => $verifications->whereNotNull('verification_score')->avg('verification_score') ?? 0,
        ];
    }
}
