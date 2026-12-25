<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Services\LocalEntity\EntitySchemaProjector;
use App\Services\Site\SiteUrlGenerator;
use App\Support\LocalEntity\LocalEntityContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API v1 线下实体（门店/工厂/服务网点）只读出口。
 *
 * 供 df_geo_bridge 等外部站点拉取已发布的线下实体档案、文本摘要与 Schema.org JSON-LD 节点；
 * 支持通过 base_url 与 path_prefix 把 @id / url / parentOrganization 重写到外部站点域名。
 */
class LocalEntityController extends BaseApiController
{
    public function __construct(
        private readonly EntitySchemaProjector $projector,
        private readonly SiteUrlGenerator $urls,
    ) {}

    /**
     * GET /api/v1/local-entities
     *
     * 查询参数：
     * - site_id: int (默认 0 主站；传 -1 表示不限站点)
     * - kind: string (store | factory | service_point)
     * - base_url: string (外部站点根域名，如 https://www.example.com)
     * - path_prefix: string (实体页路径前缀，默认 /locations)
     * - updated_after: string (ISO8601 时间戳，用于增量拉取)
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:-1'],
            'kind' => ['nullable', 'string', 'in:'.implode(',', LocalEntityContract::kinds())],
            'base_url' => ['nullable', 'url', 'max:255'],
            'path_prefix' => ['nullable', 'string', 'max:80', 'regex:/^\/[A-Za-z0-9\/_-]*$/'],
            'updated_after' => ['nullable', 'date'],
        ]);

        $siteId = (int) ($validated['site_id'] ?? 0);
        $baseUrl = isset($validated['base_url']) ? rtrim((string) $validated['base_url'], '/') : null;
        $pathPrefix = $this->normalizePathPrefix((string) ($validated['path_prefix'] ?? '/locations'));

        $entities = LocalEntity::query()
            ->published()
            ->when($siteId >= 0, fn ($q) => $q->forSite($siteId))
            ->when(! empty($validated['kind']), fn ($q) => $q->kind((string) $validated['kind']))
            ->when(! empty($validated['updated_after']), fn ($q) => $q->where('updated_at', '>=', (string) $validated['updated_after']))
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $items = [];
        $schemaNodes = [];
        foreach ($entities as $entity) {
            if (! $entity->isPublished()) {
                continue;
            }
            $formatted = $this->formatEntity($entity, $baseUrl, $pathPrefix);
            $items[] = $formatted;
            if ($formatted['schema_node'] !== []) {
                $schemaNodes[] = $formatted['schema_node'];
            }
        }

        $homeUrl = $baseUrl ?? rtrim($this->resolveHomeUrl(max($siteId, 0)), '/');

        return $this->success($request, [
            'items' => $items,
            'total' => count($items),
            'schema_nodes' => $schemaNodes,
            'organization_id' => $homeUrl.'/#organization',
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * GET /api/v1/local-entities/{entity}（支持数字 ID 或 slug）
     */
    public function show(Request $request, string $entity): JsonResponse
    {
        $validated = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:0'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'path_prefix' => ['nullable', 'string', 'max:80', 'regex:/^\/[A-Za-z0-9\/_-]*$/'],
        ]);

        $siteId = (int) ($validated['site_id'] ?? 0);
        $query = LocalEntity::query()->published();

        $record = ctype_digit($entity)
            ? $query->whereKey((int) $entity)->first()
            : $query->forSite($siteId)->where('slug', $entity)->first();

        if (! $record instanceof LocalEntity || ! $record->isPublished()) {
            throw new ApiException('not_found', '线下实体不存在或未发布', 404);
        }

        $baseUrl = isset($validated['base_url']) ? rtrim((string) $validated['base_url'], '/') : null;
        $pathPrefix = $this->normalizePathPrefix((string) ($validated['path_prefix'] ?? '/locations'));

        return $this->success($request, $this->formatEntity($record, $baseUrl, $pathPrefix));
    }

    /** @return array<string, mixed> */
    private function formatEntity(LocalEntity $entity, ?string $overrideBaseUrl, string $pathPrefix): array
    {
        $homeUrl = $overrideBaseUrl ?? rtrim($this->resolveHomeUrl((int) $entity->site_id), '/');
        $entityUrl = $homeUrl.$pathPrefix.'/'.$entity->slug;
        $organizationId = $homeUrl.'/#organization';
        $profile = $entity->publishedProfile();

        return [
            'id' => (int) $entity->id,
            'site_id' => (int) $entity->site_id,
            'kind' => (string) $entity->kind,
            'slug' => (string) $entity->slug,
            'name' => (string) $entity->name,
            'is_primary' => (bool) $entity->is_primary,
            'sort_order' => (int) $entity->sort_order,
            'entity_url' => $entityUrl,
            'published_hash' => (string) ($entity->published_hash ?? ''),
            'profile' => $profile,
            'summary_lines' => $this->projector->summaryLines($entity->kind, $profile),
            'schema_node' => $this->projector->node($entity->kind, $profile, $entityUrl, $homeUrl, $organizationId),
            'published_at' => $entity->published_at?->toIso8601String(),
            'updated_at' => $entity->updated_at?->toIso8601String(),
        ];
    }

    private function resolveHomeUrl(int $siteId): string
    {
        if ($siteId === 0) {
            return $this->urls->home();
        }
        $hostname = HostedSiteProfile::query()->whereKey($siteId)->value('hostname');

        return is_string($hostname) && $hostname !== ''
            ? 'https://'.$hostname
            : $this->urls->home();
    }

    private function normalizePathPrefix(string $prefix): string
    {
        $trimmed = rtrim(trim($prefix), '/');

        return $trimmed === '' ? '' : $trimmed;
    }
}
