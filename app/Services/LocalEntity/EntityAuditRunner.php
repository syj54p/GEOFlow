<?php

declare(strict_types=1);

namespace App\Services\LocalEntity;

use App\Models\Article;
use App\Models\LocalEntity;
use App\Support\LocalEntity\LocalEntityContract;

/**
 * 组装对账上下文并落库审计结果。对账是管理端主动动作，因此允许扫正文，但严格设上界，避免无界查询。
 */
final class EntityAuditRunner
{
    private const ARTICLE_SCAN_LIMIT = 40;

    private const ARTICLE_TEXT_CHARS = 8000;

    private const REGION_SCAN_LIMIT = 15;

    public function __construct(
        private readonly EntityConsistencyAuditor $auditor,
    ) {}

    /** @return array{score:int, grade:string, findings: list<array<string, mixed>>, scanned: array<string,int>} */
    public function run(LocalEntity $entity, string $siteUrl = ''): array
    {
        $context = $this->context($entity, $siteUrl);
        $result = $this->auditor->audit($entity, $context['data']);
        $result['scanned'] = $context['scanned'];
        $result['audited_at'] = now()->toIso8601String();
        $entity->forceFill(['last_audit_json' => $result, 'last_audit_at' => now()])->save();

        return $result;
    }

    /** @return array{data: array<string, mixed>, scanned: array<string, int>} */
    public function context(LocalEntity $entity, string $siteUrl = ''): array
    {
        $profile = $entity->publishedProfile();
        if ($profile === []) {
            $profile = $entity->draftProfile();
        }

        $areas = array_slice(array_values(array_filter(array_map('strval',
            (array) ($profile['coverage']['coverage.areas'] ?? [])))), 0, self::REGION_SCAN_LIMIT);
        $articles = $this->articleExcerpts();
        $siblings = $this->siblings($entity);

        return [
            'data' => [
                'articles' => $articles,
                'region_page_counts' => $this->regionCounts($areas),
                'sibling_entities' => $siblings,
                'site_url' => $siteUrl,
            ],
            'scanned' => [
                'articles' => count($articles),
                'regions' => count($areas),
                'siblings' => count($siblings),
            ],
        ];
    }

    /** @return list<array{label:string, text:string}> */
    private function articleExcerpts(): array
    {
        $articles = Article::query()
            ->where('status', 'published')
            ->where(function ($query): void {
                $query->where('content', 'like', '%电话%')
                    ->orWhere('content', 'like', '%热线%')
                    ->orWhere('content', 'like', '%地址%')
                    ->orWhere('content', 'like', '%营业%');
            })
            ->orderByDesc('published_at')
            ->limit(self::ARTICLE_SCAN_LIMIT)
            ->get(['id', 'title', 'content']);

        return $articles->map(fn (Article $article): array => [
            'label' => (string) $article->title,
            'text' => mb_substr((string) $article->content, 0, self::ARTICLE_TEXT_CHARS),
        ])->all();
    }

    /**
     * 按区域做聚合计数，避免把正文整表读进内存。
     *
     * @param  list<string>  $areas
     * @return array<string, int>
     */
    private function regionCounts(array $areas): array
    {
        if ($areas === []) {
            return [];
        }
        $counts = [];
        foreach ($areas as $area) {
            $needle = '%'.$area.'%';
            $counts[$area] = Article::query()
                ->where('status', 'published')
                ->where(function ($query) use ($needle): void {
                    $query->where('title', 'like', $needle)->orWhere('content', 'like', $needle);
                })
                ->count();
        }

        return $counts;
    }

    /** @return list<array<string, mixed>> */
    private function siblings(LocalEntity $entity): array
    {
        $siblings = LocalEntity::query()
            ->where('site_id', $entity->site_id)
            ->whereKeyNot($entity->getKey())
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->limit(50)
            ->get();

        $out = [];
        foreach ($siblings as $sibling) {
            $siblingProfile = $sibling->publishedProfile();
            $out[] = [
                'slug' => (string) $sibling->slug,
                'name' => (string) $sibling->name,
                'latitude' => (string) ($siblingProfile['location']['location.latitude'] ?? ''),
                'longitude' => (string) ($siblingProfile['location']['location.longitude'] ?? ''),
                'street' => (string) ($siblingProfile['location']['location.street'] ?? ''),
            ];
        }

        return $out;
    }

}
