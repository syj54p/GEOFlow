<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Models\CrawlerMonitoredSite;
use App\Models\CrawlerServer;
use App\Services\GeoFlow\CrawlerMonitor\CrawlerDeploymentTemplateService;
use App\Services\GeoFlow\CrawlerMonitor\CrawlerMonitorQueryService;
use App\Services\GeoFlow\CrawlerMonitor\DomainNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * AI 爬虫监管 API 控制器。
 *
 * 包含两套隔离面：
 * 1. 租户只读接口（/crawler-monitor/*）：必须经过 api.tenant + api.scope:crawler-monitor:read，强制按 site_id 隔离。
 * 2. 内部运维管理接口（/crawler-monitor/admin/*）：必须经过 api.scope:crawler-monitor:manage 并校验活跃管理员身份。
 */
class CrawlerMonitorApiController extends BaseApiController
{
    use ResolvesTenant;

    public function __construct(
        private readonly CrawlerMonitorQueryService $queryService,
        private readonly CrawlerDeploymentTemplateService $templateService,
    ) {}

    // ──────────────────── 租户只读面（df_geo_bridge / 客户站点后台） ────────────────────

    public function overview(Request $request): JsonResponse
    {
        $siteId = $this->requireTenantId($request);
        $range = $this->queryService->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
        $monitoredSiteId = $this->parseOptionalPositiveInt($request->query('monitored_site_id'));

        return $this->success(
            $request,
            $this->queryService->getTenantOverview($siteId, $range, $monitoredSiteId)
        );
    }

    public function bots(Request $request): JsonResponse
    {
        $siteId = $this->requireTenantId($request);
        $range = $this->queryService->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
        $monitoredSiteId = $this->parseOptionalPositiveInt($request->query('monitored_site_id'));

        return $this->success(
            $request,
            $this->queryService->getTenantBots($siteId, $range, $monitoredSiteId)
        );
    }

    public function topUrls(Request $request): JsonResponse
    {
        $siteId = $this->requireTenantId($request);
        $range = $this->queryService->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
        $monitoredSiteId = $this->parseOptionalPositiveInt($request->query('monitored_site_id'));
        $limit = max(1, min(100, (int) $request->query('limit', 30)));
        $category = $request->query('category') ? trim((string) $request->query('category')) : null;

        return $this->success(
            $request,
            $this->queryService->getTenantTopUrls($siteId, $range, $limit, $monitoredSiteId, $category)
        );
    }

    // ──────────────────── 内部运维总控管理面 ────────────────────

    public function adminOverview(Request $request): JsonResponse
    {
        $this->executionAdmin($request);
        $range = $this->queryService->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
        $monitoredSiteId = $this->parseOptionalPositiveInt($request->query('monitored_site_id'));

        return $this->success(
            $request,
            $this->queryService->getGlobalOverview($range, $monitoredSiteId)
        );
    }

    public function adminUnmatchedHosts(Request $request): JsonResponse
    {
        $this->executionAdmin($request);
        $range = $this->queryService->resolveDateRange(
            $request->query('period') ? (string) $request->query('period') : null,
            $request->query('date_from') ? (string) $request->query('date_from') : null,
            $request->query('date_to') ? (string) $request->query('date_to') : null,
        );
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        return $this->success($request, [
            'range' => $range,
            'items' => $this->queryService->getUnmatchedHosts($range, $limit),
        ]);
    }

    public function listServers(Request $request): JsonResponse
    {
        $this->executionAdmin($request);
        $staleMinutes = max(1, (int) config('geoflow.crawler_monitor.stale_server_minutes', 15));

        $servers = CrawlerServer::query()
            ->orderByDesc('id')
            ->get()
            ->map(static fn (CrawlerServer $server): array => [
                'id' => (int) $server->id,
                'server_code' => $server->server_code,
                'name' => $server->name,
                'environment' => $server->environment,
                'ip_hint' => $server->ip_hint,
                'token_prefix' => $server->token_prefix,
                'status' => $server->status,
                'online' => $server->isOnline($staleMinutes),
                'last_seen_at' => $server->last_seen_at?->toIso8601String(),
                'last_batch_events' => (int) $server->last_batch_events,
                'total_events_ingested' => (int) $server->total_events_ingested,
                'notes' => $server->notes,
                'created_at' => $server->created_at?->toIso8601String(),
            ])
            ->all();

        return $this->success($request, ['items' => $servers]);
    }

    public function storeServer(Request $request): JsonResponse
    {
        $this->executionAdmin($request);

        $validated = $request->validate([
            'server_code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._-]*$/i', 'unique:crawler_servers,server_code'],
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['sometimes', 'string', Rule::in(CrawlerServer::ENVIRONMENTS)],
            'ip_hint' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $issued = CrawlerServer::generateIngestToken();

        $server = CrawlerServer::query()->create([
            'server_code' => strtolower(trim($validated['server_code'])),
            'name' => trim($validated['name']),
            'environment' => $validated['environment'] ?? 'linux_baota',
            'ip_hint' => isset($validated['ip_hint']) ? trim((string) $validated['ip_hint']) : null,
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
            'status' => CrawlerServer::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
        ]);

        return $this->success($request, [
            'server' => [
                'id' => (int) $server->id,
                'server_code' => $server->server_code,
                'name' => $server->name,
                'environment' => $server->environment,
                'ip_hint' => $server->ip_hint,
                'token_prefix' => $server->token_prefix,
                'status' => $server->status,
            ],
            'ingest_token' => $issued['plain_token'],
            'deployment_bundle' => $this->templateService->buildBundle($server, $issued['plain_token']),
        ], 201);
    }

    public function updateServer(Request $request, int $serverId): JsonResponse
    {
        $this->executionAdmin($request);

        $server = CrawlerServer::query()->whereKey($serverId)->first();
        if (! $server instanceof CrawlerServer) {
            throw new ApiException('not_found', '服务器节点不存在', 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'environment' => ['sometimes', 'string', Rule::in(CrawlerServer::ENVIRONMENTS)],
            'ip_hint' => ['nullable', 'string', 'max:64'],
            'status' => ['sometimes', 'string', Rule::in([CrawlerServer::STATUS_ACTIVE, CrawlerServer::STATUS_DISABLED])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $server->fill($validated)->save();

        return $this->success($request, [
            'id' => (int) $server->id,
            'server_code' => $server->server_code,
            'name' => $server->name,
            'environment' => $server->environment,
            'ip_hint' => $server->ip_hint,
            'token_prefix' => $server->token_prefix,
            'status' => $server->status,
            'notes' => $server->notes,
        ]);
    }

    public function rotateServerToken(Request $request, int $serverId): JsonResponse
    {
        $this->executionAdmin($request);

        $server = CrawlerServer::query()->whereKey($serverId)->first();
        if (! $server instanceof CrawlerServer) {
            throw new ApiException('not_found', '服务器节点不存在', 404);
        }

        $issued = CrawlerServer::generateIngestToken();
        $server->forceFill([
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
        ])->save();

        return $this->success($request, [
            'id' => (int) $server->id,
            'server_code' => $server->server_code,
            'token_prefix' => $server->token_prefix,
            'ingest_token' => $issued['plain_token'],
            'deployment_bundle' => $this->templateService->buildBundle($server, $issued['plain_token']),
        ]);
    }

    public function serverDeploymentBundle(Request $request, int $serverId): JsonResponse
    {
        $this->executionAdmin($request);

        $server = CrawlerServer::query()->whereKey($serverId)->first();
        if (! $server instanceof CrawlerServer) {
            throw new ApiException('not_found', '服务器节点不存在', 404);
        }

        return $this->success($request, $this->templateService->buildBundle($server));
    }

    public function listSites(Request $request): JsonResponse
    {
        $this->executionAdmin($request);

        $sites = CrawlerMonitoredSite::query()
            ->orderByDesc('id')
            ->get()
            ->map(static fn (CrawlerMonitoredSite $site): array => [
                'id' => (int) $site->id,
                'site_id' => $site->site_id !== null ? (int) $site->site_id : null,
                'customer_name' => $site->customer_name,
                'primary_domain' => $site->primary_domain,
                'domain_aliases' => array_values((array) ($site->domain_aliases ?? [])),
                'strip_query_params' => (bool) $site->strip_query_params,
                'status' => $site->status,
                'notes' => $site->notes,
                'created_at' => $site->created_at?->toIso8601String(),
            ])
            ->all();

        return $this->success($request, ['items' => $sites]);
    }

    public function storeSite(Request $request): JsonResponse
    {
        $this->executionAdmin($request);

        $validated = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'max:120'],
            'primary_domain' => ['required', 'string', 'max:255'],
            'domain_aliases' => ['sometimes', 'array', 'max:32'],
            'domain_aliases.*' => ['string', 'max:255'],
            'strip_query_params' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::in([CrawlerMonitoredSite::STATUS_ACTIVE, CrawlerMonitoredSite::STATUS_PAUSED])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $primaryDomain = DomainNormalizer::normalizeSiteDomain($validated['primary_domain']);
        if ($primaryDomain === null) {
            throw new ApiException('validation_failed', '主域名格式无效（禁止裸 IP 或 localhost）', 422, [
                'field_errors' => ['primary_domain' => '请输入有效域名'],
            ]);
        }

        $aliases = $this->normalizeAliases((array) ($validated['domain_aliases'] ?? []), $primaryDomain);
        $this->assertDomainsNotConflicting(array_merge([$primaryDomain], $aliases));

        $site = CrawlerMonitoredSite::query()->create([
            'site_id' => $validated['site_id'] ?? null,
            'customer_name' => trim($validated['customer_name']),
            'primary_domain' => $primaryDomain,
            'domain_aliases' => $aliases,
            'strip_query_params' => (bool) ($validated['strip_query_params'] ?? true),
            'status' => $validated['status'] ?? CrawlerMonitoredSite::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
        ]);

        return $this->success($request, [
            'id' => (int) $site->id,
            'site_id' => $site->site_id !== null ? (int) $site->site_id : null,
            'customer_name' => $site->customer_name,
            'primary_domain' => $site->primary_domain,
            'domain_aliases' => array_values((array) ($site->domain_aliases ?? [])),
            'strip_query_params' => (bool) $site->strip_query_params,
            'status' => $site->status,
            'notes' => $site->notes,
        ], 201);
    }

    public function updateSite(Request $request, int $monitoredSiteId): JsonResponse
    {
        $this->executionAdmin($request);

        $site = CrawlerMonitoredSite::query()->whereKey($monitoredSiteId)->first();
        if (! $site instanceof CrawlerMonitoredSite) {
            throw new ApiException('not_found', '监控站点不存在', 404);
        }

        $validated = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'customer_name' => ['sometimes', 'string', 'max:120'],
            'primary_domain' => ['sometimes', 'string', 'max:255'],
            'domain_aliases' => ['sometimes', 'array', 'max:32'],
            'domain_aliases.*' => ['string', 'max:255'],
            'strip_query_params' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::in([CrawlerMonitoredSite::STATUS_ACTIVE, CrawlerMonitoredSite::STATUS_PAUSED])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $primaryDomain = $site->primary_domain;
        if (array_key_exists('primary_domain', $validated)) {
            $normalized = DomainNormalizer::normalizeSiteDomain($validated['primary_domain']);
            if ($normalized === null) {
                throw new ApiException('validation_failed', '主域名格式无效', 422);
            }
            $primaryDomain = $normalized;
            $validated['primary_domain'] = $primaryDomain;
        }

        $aliases = array_key_exists('domain_aliases', $validated)
            ? $this->normalizeAliases((array) $validated['domain_aliases'], $primaryDomain)
            : $this->normalizeAliases((array) ($site->domain_aliases ?? []), $primaryDomain);

        $validated['domain_aliases'] = $aliases;
        $this->assertDomainsNotConflicting(array_merge([$primaryDomain], $aliases), (int) $site->id);

        $site->fill($validated)->save();

        return $this->success($request, [
            'id' => (int) $site->id,
            'site_id' => $site->site_id !== null ? (int) $site->site_id : null,
            'customer_name' => $site->customer_name,
            'primary_domain' => $site->primary_domain,
            'domain_aliases' => array_values((array) ($site->domain_aliases ?? [])),
            'strip_query_params' => (bool) $site->strip_query_params,
            'status' => $site->status,
            'notes' => $site->notes,
        ]);
    }

    public function destroySite(Request $request, int $monitoredSiteId): JsonResponse
    {
        $this->executionAdmin($request);

        $site = CrawlerMonitoredSite::query()->whereKey($monitoredSiteId)->first();
        if (! $site instanceof CrawlerMonitoredSite) {
            throw new ApiException('not_found', '监控站点不存在', 404);
        }

        $site->delete();

        return $this->success($request, ['deleted' => true, 'id' => $monitoredSiteId]);
    }

    private function requireTenantId(Request $request): int
    {
        $siteId = $this->tenantId($request);
        if ($siteId === null || $siteId <= 0) {
            throw new ApiException('tenant_required', '缺少有效租户 site_id', 422);
        }

        return $siteId;
    }

    private function parseOptionalPositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || (int) $value <= 0) {
            throw new ApiException('validation_failed', 'monitored_site_id 必须为正整数', 422);
        }

        return (int) $value;
    }

    /**
     * @param  list<mixed>  $rawAliases
     * @return list<string>
     */
    private function normalizeAliases(array $rawAliases, string $primaryDomain): array
    {
        $result = [];
        foreach ($rawAliases as $alias) {
            if (! is_string($alias)) {
                continue;
            }
            $normalized = DomainNormalizer::normalizeSiteDomain($alias);
            if ($normalized === null) {
                throw new ApiException('validation_failed', '域名别名格式无效：'.$alias, 422);
            }
            if ($normalized !== $primaryDomain && ! in_array($normalized, $result, true)) {
                $result[] = $normalized;
            }
        }

        return $result;
    }

    /**
     * 防止同一域名被绑定到两个不同客户站点导致拆包串户。
     *
     * @param  list<string>  $candidateDomains
     */
    private function assertDomainsNotConflicting(array $candidateDomains, ?int $ignoreSiteId = null): void
    {
        $existing = CrawlerMonitoredSite::query()
            ->when($ignoreSiteId !== null, fn ($q) => $q->where('id', '!=', $ignoreSiteId))
            ->get(['id', 'primary_domain', 'domain_aliases']);

        foreach ($existing as $site) {
            $overlap = array_values(array_intersect($candidateDomains, $site->allNormalizedDomains()));
            if ($overlap !== []) {
                throw new ApiException(
                    'domain_conflict',
                    '域名已被其他监控站点占用：'.implode(', ', $overlap),
                    409,
                    ['conflicting_domains' => $overlap, 'existing_monitored_site_id' => (int) $site->id]
                );
            }
        }
    }
}
