<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * DA-01: 域名权威性评估
 *
 * 基于域名类型、域名年龄、品牌知名度评估内容的域名权威性。
 * 高权威性域名包括：.gov/.edu、知名媒体、行业权威机构等。
 *
 * 评分标准（满分 100）：
 * - 域名类型 (40分): 政府/教育/知名媒体 > 企业官网 > 个人网站
 * - 域名年龄 (30分): >5年 > 1-5年 > <1年
 * - 品牌知名度 (30分): 广泛知名 > 行业知名 > 知名度低
 */
final class DomainAuthorityChecker implements DiagnosisCheckerInterface
{
    /**
     * 高权威性域名 TLD 列表
     */
    private const HIGH_AUTHORITY_TLDS = [
        '.gov', '.gov.cn', '.edu', '.edu.cn', '.ac.cn',
        '.mil', '.int',
    ];

    /**
     * 中等权威性域名 TLD 列表
     */
    private const MEDIUM_AUTHORITY_TLDS = [
        '.com', '.cn', '.net', '.org', '.com.cn', '.net.cn', '.org.cn',
    ];

    /**
     * 知名媒体/平台域名（示例列表，可扩展）
     */
    private const KNOWN_MEDIA_DOMAINS = [
        'xinhuanet.com', 'people.com.cn', 'cctv.com', 'chinadaily.com.cn',
        'bbc.com', 'cnn.com', 'reuters.com', 'nytimes.com', 'theguardian.com',
        'qq.com', '163.com', 'sina.com.cn', 'sohu.com', 'ifeng.com',
    ];

    /**
     * 专业平台域名
     */
    private const PROFESSIONAL_PLATFORMS = [
        'zhihu.com', 'medium.com', 'csdn.net', 'jianshu.com',
        'linkedin.com', 'github.com', 'stackoverflow.com',
    ];

    public function checkId(): string
    {
        return 'DA-01';
    }

    public function dimension(): string
    {
        return 'domain_authority';
    }

    public function defaultSeverity(): string
    {
        return 'medium';
    }

    public function check(Article $article, array $context = []): array
    {
        // 从上下文获取域名信息（如有）
        $domain = $context['source_domain'] ?? $this->extractDomainFromArticle($article);
        $domainAge = $context['domain_age_years'] ?? null;
        $brandRecognition = $context['brand_recognition'] ?? 'unknown';

        // 计算各维度分数
        $tldScore = $this->scoreTld($domain);
        $ageScore = $this->scoreDomainAge($domainAge);
        $brandScore = $this->scoreBrandRecognition($brandRecognition, $domain);

        $totalScore = $tldScore + $ageScore + $brandScore;

        // 确定等级
        $passed = $totalScore >= 50;
        $level = $this->getAuthorityLevel($totalScore);

        if ($passed) {
            return [
                'passed' => true,
                'score' => $totalScore,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '域名权威性良好',
                    'description' => "域名 {$domain} 权威性评分 {$totalScore}/100（{$level}），具备较强的引用可信度",
                    'severity' => 'info',
                    'dimension' => $this->dimension(),
                    'details' => [
                        'domain' => $domain,
                        'tld_score' => $tldScore,
                        'age_score' => $ageScore,
                        'brand_score' => $brandScore,
                        'level' => $level,
                    ],
                ],
                'recommendation' => null,
            ];
        }

        return [
            'passed' => false,
            'score' => $totalScore,
            'finding' => [
                'id' => $this->checkId(),
                'title' => '域名权威性不足',
                'description' => "域名 {$domain} 权威性评分 {$totalScore}/100（{$level}），可能影响内容被 AI 引用的概率",
                'severity' => $this->defaultSeverity(),
                'dimension' => $this->dimension(),
                'details' => [
                    'domain' => $domain,
                    'tld_score' => $tldScore,
                    'age_score' => $ageScore,
                    'brand_score' => $brandScore,
                    'level' => $level,
                ],
            ],
            'recommendation' => [
                'id' => $this->checkId(),
                'title' => '提升域名权威性',
                'description' => '考虑在高权威性平台发布内容，或通过 SEO 建设提升域名权重',
                'impact_score' => 8,
                'fix_guide' => '1) 在知乎、Medium、行业垂直网站等高权重平台同步发布；2) 获取高质量外链；3) 持续产出优质内容建立品牌',
                'auto_fixable' => false,
            ],
        ];
    }

    /**
     * 从文章内容中提取域名（如果有来源信息）
     */
    private function extractDomainFromArticle(Article $article): string
    {
        // 尝试从文章的 meta 数据或关联的站点获取域名
        $siteUrl = $article->site?->url ?? '';
        if ($siteUrl) {
            return parse_url($siteUrl, PHP_URL_HOST) ?: 'unknown.com';
        }

        return 'unknown.com';
    }

    /**
     * 评估域名类型得分（满分 40）
     */
    private function scoreTld(string $domain): int
    {
        if (empty($domain) || $domain === 'unknown.com') {
            return 15; // 未知域名给中等偏下分数
        }

        $domain = strtolower($domain);

        // 检查是否为高权威性 TLD
        foreach (self::HIGH_AUTHORITY_TLDS as $tld) {
            if (str_ends_with($domain, $tld)) {
                return 40;
            }
        }

        // 检查是否为知名媒体
        foreach (self::KNOWN_MEDIA_DOMAINS as $mediaDomain) {
            if ($domain === $mediaDomain || str_ends_with($domain, '.' . $mediaDomain)) {
                return 35;
            }
        }

        // 检查是否为专业平台
        foreach (self::PROFESSIONAL_PLATFORMS as $platform) {
            if ($domain === $platform || str_ends_with($domain, '.' . $platform)) {
                return 30;
            }
        }

        // 检查是否为中等权威性 TLD
        foreach (self::MEDIUM_AUTHORITY_TLDS as $tld) {
            if (str_ends_with($domain, $tld)) {
                return 20;
            }
        }

        // 其他 TLD
        return 10;
    }

    /**
     * 评估域名年龄得分（满分 30）
     */
    private function scoreDomainAge(?int $ageYears): int
    {
        if ($ageYears === null) {
            return 15; // 未知年龄给中等分数
        }

        if ($ageYears >= 5) {
            return 30;
        }

        if ($ageYears >= 1) {
            return 20;
        }

        if ($ageYears >= 0.5) {
            return 10;
        }

        return 5;
    }

    /**
     * 评估品牌知名度得分（满分 30）
     */
    private function scoreBrandRecognition(string $recognition, string $domain): int
    {
        // 如果上下文中明确指定了品牌知名度
        return match ($recognition) {
            'high' => 30,
            'medium' => 20,
            'low' => 10,
            default => $this->inferBrandRecognition($domain),
        };
    }

    /**
     * 从域名推断品牌知名度
     */
    private function inferBrandRecognition(string $domain): int
    {
        // 已知的高知名度域名
        $highRecognitionDomains = array_merge(
            self::KNOWN_MEDIA_DOMAINS,
            ['google.com', 'apple.com', 'microsoft.com', 'amazon.com', 'facebook.com', 'twitter.com']
        );

        foreach ($highRecognitionDomains as $knownDomain) {
            if ($domain === $knownDomain || str_ends_with($domain, '.' . $knownDomain)) {
                return 30;
            }
        }

        // 专业平台视为中等知名度
        foreach (self::PROFESSIONAL_PLATFORMS as $platform) {
            if ($domain === $platform || str_ends_with($domain, '.' . $platform)) {
                return 20;
            }
        }

        // 默认为低知名度
        return 10;
    }

    /**
     * 获取权威性等级标签
     */
    private function getAuthorityLevel(int $score): string
    {
        return match (true) {
            $score >= 70 => '高',
            $score >= 40 => '中',
            default => '低',
        };
    }
}
