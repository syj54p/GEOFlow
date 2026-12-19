<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * TG-01: llms.txt 规范与信噪比审计
 *
 * 检查站点是否配置了规范的 /llms.txt 入口（<=15KB 信噪比预算、无软 404 / 登录页跳转、包含 H1 与实体引用）。
 */
final class LlmsTxtChecker implements DiagnosisCheckerInterface
{
    private const MAX_RECOMMENDED_BYTES = 15360;

    public function checkId(): string
    {
        return 'TG-01';
    }

    public function dimension(): string
    {
        return 'technical_geo';
    }

    public function defaultSeverity(): string
    {
        return 'high';
    }

    public function check(Article $article, array $context = []): array
    {
        $siteSettings = $context['site_settings'] ?? null;
        $siteUrl = $siteSettings['site_url'] ?? config('app.url', '');

        if (empty($siteUrl)) {
            return [
                'passed' => false,
                'score' => 0,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '站点 URL 未配置',
                    'description' => '无法检查 llms.txt，请先在站点设置中配置 URL',
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '配置站点 URL',
                    'description' => 'llms.txt 检查需要站点 URL',
                    'impact_score' => 7,
                    'fix_guide' => '在"系统设置 → 站点设置"中填写完整的站点 URL（如 https://example.com）',
                    'auto_fixable' => true,
                ],
            ];
        }

        $llmsTxtUrl = rtrim($siteUrl, '/').'/llms.txt';
        $probe = $this->fetchLlmsTxt($llmsTxtUrl);

        if (! $probe['ok']) {
            return [
                'passed' => false,
                'score' => 0,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'llms.txt 不可达或存在重定向/软 404 异常',
                    'description' => "{$llmsTxtUrl} 无法正常访问（{$probe['reason']}），AI 引擎无法通过此文件发现站点内容",
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '修复或创建规范的 llms.txt 文件',
                    'description' => 'llms.txt 应返回 HTTP 200 text/plain 且不跳转登录页或返回 HTML 错误页',
                    'impact_score' => 9,
                    'fix_guide' => "确保 {$llmsTxtUrl} 直接返回 HTTP 200 纯文本，包含单行 # 站点名称、> 摘要与核心链接列表",
                    'auto_fixable' => true,
                ],
            ];
        }

        $content = $probe['body'];
        $byteLength = strlen($content);
        $host = parse_url($siteUrl, PHP_URL_HOST) ?: '';
        $hasH1 = (bool) preg_match('/^#\s+.+/m', $content);
        $hasSiteInfo = ($host !== '' && stripos($content, $host) !== false) || mb_strlen(trim($content)) > 50;

        if (! $hasSiteInfo || ! $hasH1) {
            return [
                'passed' => false,
                'score' => 40,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'llms.txt 结构或内容不完整',
                    'description' => 'llms.txt 文件可达，但缺少标准 # 站点标题或有效站点链接信息',
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '补充 llms.txt 结构化内容',
                    'description' => 'llms.txt 应包含单行 H1 标题、> 摘要、核心页面链接与 ## About / Canonical Entity 实体锚点',
                    'impact_score' => 6,
                    'fix_guide' => '在 llms.txt 顶部添加 # 站点名 与 > 一句话简介，并列出核心专题与支柱文章链接',
                    'auto_fixable' => true,
                ],
            ];
        }

        if ($byteLength > self::MAX_RECOMMENDED_BYTES) {
            $kb = round($byteLength / 1024, 1);

            return [
                'passed' => true,
                'score' => 75,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'llms.txt 体积超出 15KB 信噪比预算',
                    'description' => "{$llmsTxtUrl} 当前大小为 {$kb} KB，建议控制在 15 KB 以内并将全量归档拆分至 /llms-full.txt",
                    'severity' => 'low',
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '精简 llms.txt 至 15KB 以内',
                    'description' => '过大的索引文件会稀释 AI Agent 单次上下文信噪比',
                    'impact_score' => 4,
                    'fix_guide' => '仅在 /llms.txt 保留核心专题与精选支柱内容，全量链接移入 /llms-full.txt 并在 ## Optional 中引用',
                    'auto_fixable' => true,
                ],
            ];
        }

        return [
            'passed' => true,
            'score' => 100,
            'finding' => [
                'id' => $this->checkId(),
                'title' => 'llms.txt 规范且信噪比良好',
                'description' => "{$llmsTxtUrl} 可正常访问（".round($byteLength / 1024, 1).' KB），符合结构与体积预算',
                'severity' => 'info',
                'dimension' => $this->dimension(),
            ],
            'recommendation' => null,
        ];
    }

    /**
     * @return array{ok:bool,body:string,reason:string}
     */
    private function fetchLlmsTxt(string $url): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 5,
                'follow_location' => 0,
                'ignore_errors' => true,
                'header' => "User-Agent: GEOFlow-LlmsTxtChecker/1.0\r\nAccept: text/plain,text/markdown,*/*\r\n",
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        $headers = $http_response_header ?? [];
        if ($body === false || $headers === []) {
            return ['ok' => false, 'body' => '', 'reason' => '网络不可达或连接超时'];
        }

        $statusLine = (string) ($headers[0] ?? '');
        if (! preg_match('/\s(200)\s/', $statusLine)) {
            return ['ok' => false, 'body' => '', 'reason' => '非 HTTP 200 状态：'.trim($statusLine)];
        }

        $trimmed = ltrim($body);
        if (preg_match('/^<(?:!doctype|html|head|body)\b/i', $trimmed)) {
            return ['ok' => false, 'body' => '', 'reason' => '返回了 HTML 页面（疑似软 404 或登录拦截页）'];
        }

        return ['ok' => true, 'body' => $body, 'reason' => 'OK'];
    }
}
