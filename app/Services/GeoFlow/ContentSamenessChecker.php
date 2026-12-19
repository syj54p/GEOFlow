<?php

declare(strict_types=1);

namespace App\Services\GeoFlow;

use App\Models\Article;

/**
 * 跨页模板同质化检测器（借鉴 seo-content-factory-audit Sameness Test）。
 *
 * 防止批量生成的垂直文章退化为"仅替换地名/行业词/数字的套模板内容"（Scaled Content Abuse），
 * 同时校验首段 AI 套话开头（Content Chisel 规则）。
 */
final class ContentSamenessChecker
{
    /**
     * 常见低信息密度 AI 废话开头匹配规则。
     *
     * @var list<string>
     */
    private const THROAT_CLEARING_PATTERNS = [
        '/^在当今(?:快速发展|日新月异|数字化|信息爆炸|竞争激烈)的[^。！？\n]{2,30}[，,]/u',
        '/^随着(?:科技|人工智能|互联网|市场|时代)的(?:不断|快速|飞速)?发展[，,]/u',
        '/^无论你是(?:初创企业|中小企业|个人开发者|新手)还是[^。！？\n]{2,25}[，,]/u',
        '/^In today[\'’]s fast-paced digital (?:landscape|world|era)/i',
        '/^Whether you are a startup or (?:an )?enterprise/i',
    ];

    /**
     * 对单篇文章与同任务/同栏目近期文章执行跨页相似度与 AI 套话评估。
     *
     * @return array{
     *     risk_level: 'pass'|'warn'|'fail',
     *     max_similarity: float,
     *     most_similar_article_id: int|null,
     *     most_similar_title: string|null,
     *     has_throat_clearing_intro: bool,
     *     matched_intro_phrase: string|null,
     *     details: array<string, float>
     * }
     */
    public function evaluate(Article $article, int $sampleLimit = 20): array
    {
        $rawContent = (string) $article->content;
        $plainText = trim(strip_tags($rawContent));

        $matchedIntro = null;
        foreach ($this->introLines($plainText) as $firstLine) {
            foreach (self::THROAT_CLEARING_PATTERNS as $pattern) {
                if (preg_match($pattern, $firstLine, $m) === 1) {
                    $matchedIntro = $m[0];
                    break 2;
                }
            }
        }

        $peersQuery = Article::query()
            ->whereKeyNot((int) $article->id)
            ->whereIn('status', ['published', 'draft', 'pending'])
            ->orderByDesc('id')
            ->limit(max(1, min(50, $sampleLimit)));

        if ($article->task_id) {
            $peersQuery->where('task_id', (int) $article->task_id);
        } elseif ($article->category_id) {
            $peersQuery->where('category_id', (int) $article->category_id);
        }

        $peers = $peersQuery->get(['id', 'title', 'content']);

        $targetMasked = $this->maskEntitiesAndNumbers($plainText);
        $target3Grams = $this->charNgrams($targetMasked, 3);
        $target4Grams = $this->charNgrams($plainText, 4);
        $targetHeadings = $this->extractHeadingOutline($rawContent);

        $maxComposite = 0.0;
        $bestPeer = null;
        $bestBreakdown = ['masked_3gram' => 0.0, 'shingle_4gram' => 0.0, 'outline' => 0.0];

        foreach ($peers as $peer) {
            $peerRaw = (string) $peer->content;
            $peerPlain = trim(strip_tags($peerRaw));
            if (mb_strlen($peerPlain) < 80) {
                continue;
            }

            $s3 = $this->jaccard($target3Grams, $this->charNgrams($this->maskEntitiesAndNumbers($peerPlain), 3));
            $s4 = $this->jaccard($target4Grams, $this->charNgrams($peerPlain, 4));
            $so = $this->jaccard($targetHeadings, $this->extractHeadingOutline($peerRaw));

            // 模板掩码骨架占 0.50，字面 4-gram 占 0.30，H2/H3 大纲占 0.20
            $composite = round($s3 * 0.50 + $s4 * 0.30 + $so * 0.20, 4);
            if ($composite > $maxComposite) {
                $maxComposite = $composite;
                $bestPeer = $peer;
                $bestBreakdown = [
                    'masked_3gram' => round($s3, 4),
                    'shingle_4gram' => round($s4, 4),
                    'outline' => round($so, 4),
                ];
            }
        }

        $riskLevel = match (true) {
            $maxComposite >= 0.72 => 'fail',
            $maxComposite >= 0.55 => 'warn',
            default => 'pass',
        };

        return [
            'risk_level' => $riskLevel,
            'max_similarity' => $maxComposite,
            'most_similar_article_id' => $bestPeer ? (int) $bestPeer->id : null,
            'most_similar_title' => $bestPeer ? (string) $bestPeer->title : null,
            'has_throat_clearing_intro' => $matchedIntro !== null,
            'matched_intro_phrase' => $matchedIntro,
            'details' => $bestBreakdown,
        ];
    }

    /**
     * 将数字、百分比、金额、年份与英文专有名词掩码为占位符，暴露"换词不换骨架"的批量模板。
     */
    public function maskEntitiesAndNumbers(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/\d+(?:\.\d+)?%?/u', '<NUM>', $text) ?? $text;
        $text = preg_replace('/[a-z][a-z0-9_-]{1,30}/u', '<ENT>', $text) ?? $text;
        $text = preg_replace('/[\s\p{P}]+/u', '', $text) ?? $text;

        return $text;
    }

    /**
     * 首段散文行：跳过 Markdown 标题与分隔线。
     *
     * 批量生成的正文以 ## 小标题开场，只看字面首行等于永远拿标题去比对套话句式，
     * 检测整条失明；取前几行散文才对应「文章开头在铺垫」这个判定本身。
     *
     * @return list<string>
     */
    private function introLines(string $plainText, int $limit = 3): array
    {
        $lines = [];
        // 不用 preg_split('/\R/')：无 /u 修饰时汉字里出现的 0x85 字节会被当成 NEL，切出行来。
        foreach (explode("\n", $plainText) as $line) {
            $line = trim(rtrim($line, "\r"));
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '---')) {
                continue;
            }
            $lines[] = $line;
            if (count($lines) >= $limit) {
                break;
            }
        }

        return $lines;
    }

    /**
     * @return array<string, true>
     */
    private function charNgrams(string $text, int $n): array
    {
        $clean = preg_replace('/\s+/u', '', $text) ?? $text;
        $len = mb_strlen($clean, 'UTF-8');
        if ($len < $n) {
            return $clean !== '' ? [$clean => true] : [];
        }
        $grams = [];
        $step = $len > 4000 ? 2 : 1;
        for ($i = 0; $i <= $len - $n; $i += $step) {
            $grams[mb_substr($clean, $i, $n, 'UTF-8')] = true;
        }

        return $grams;
    }

    /**
     * @return array<string, true>
     */
    private function extractHeadingOutline(string $content): array
    {
        $headings = [];
        if (preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', $content, $htmlMatches)) {
            foreach ($htmlMatches[1] as $h) {
                $norm = $this->maskEntitiesAndNumbers(strip_tags($h));
                if ($norm !== '') {
                    $headings[$norm] = true;
                }
            }
        }
        if (preg_match_all('/^#{2,3}\s+(.+)$/m', $content, $mdMatches)) {
            foreach ($mdMatches[1] as $h) {
                $norm = $this->maskEntitiesAndNumbers($h);
                if ($norm !== '') {
                    $headings[$norm] = true;
                }
            }
        }

        return $headings;
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private function jaccard(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $intersection;

        return $union > 0 ? $intersection / $union : 0.0;
    }
}
