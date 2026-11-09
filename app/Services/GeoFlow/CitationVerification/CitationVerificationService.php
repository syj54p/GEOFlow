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
        try {
            $response = Http::timeout(10)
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
