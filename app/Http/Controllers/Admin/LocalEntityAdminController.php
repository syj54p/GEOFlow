<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Models\LocalEntityConfirmation;
use App\Models\LocalEntityRevision;
use App\Services\LocalEntity\EntityAuditRunner;
use App\Services\LocalEntity\EntitySchemaProjector;
use App\Services\LocalEntity\LocalEntityService;
use App\Support\AdminWeb;
use App\Support\LocalEntity\LocalEntityContract;
use App\Support\LocalEntity\LocalEntityValues;
use App\Services\Site\SiteUrlGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 线下实体（门店/工厂/服务网点）主数据后台。
 */
class LocalEntityAdminController extends Controller
{
    public function __construct(
        private readonly LocalEntityService $service,
        private readonly EntityAuditRunner $runner,
        private readonly EntitySchemaProjector $projector,
        private readonly SiteUrlGenerator $urls,
    ) {}

    public function index(Request $request): View
    {
        $kind = (string) $request->query('kind', '');
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $entities = LocalEntity::query()
            ->with('confirmations')
            ->kind($kind)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)->orWhere('slug', 'like', $like);
                });
            })
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $knownGroups = array_keys(LocalEntityContract::GROUPS);
        $rows = [];
        foreach ($entities->items() as $entity) {
            $audit = (array) $entity->last_audit_json;
            $confirmed = array_keys($entity->confirmationsByGroup());
            $rows[] = [
                'entity' => $entity,
                'completeness' => $entity->completeness(publishedOnly: false),
                'score' => (int) ($audit['score'] ?? 0),
                'findings' => count((array) ($audit['findings'] ?? [])),
                'unconfirmed_groups' => count(array_diff($knownGroups, $confirmed)),
                'audited_at' => (string) ($audit['audited_at'] ?? ''),
            ];
        }

        return view('admin.local-entities.index', [
            'pageTitle' => __('admin.local_entities.page_title'),
            'activeMenu' => 'local_entities',
            'adminSiteName' => AdminWeb::siteName(),
            'kind' => $kind,
            'status' => $status,
            'search' => $search,
            'rows' => $rows,
            'pagination' => $entities,
            'kinds' => LocalEntityContract::kindLabels($this->locale()),
            'counts' => [
                'total' => LocalEntity::query()->count(),
                'published' => LocalEntity::query()->where('status', 'published')->count(),
                'unpublished' => LocalEntity::query()->whereIn('status', ['draft', 'archived'])->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $entity = new LocalEntity([
            'kind' => (string) $request->query('kind', LocalEntityContract::KIND_STORE),
            'site_id' => (int) $request->query('site_id', 0),
            'draft_json' => [],
        ]);

        return $this->formView($entity, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->payload($request);
        $this->preflight((string) $payload['kind'], $payload);

        $entity = $this->service->create($payload, $this->admin($request), (int) $payload['site_id']);
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.created'));
    }

    public function edit(Request $request, int $entityId): View
    {
        unset($request);

        return $this->formView($this->find($entityId), true);
    }

    public function update(Request $request, int $entityId): RedirectResponse
    {
        $entity = $this->find($entityId);
        $payload = $this->payload($request);
        $this->preflight((string) $payload['kind'], $payload);

        $this->service->update($entity, $payload, $this->admin($request));
        $entity->refresh();
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.saved'));
    }

    public function show(int $entityId): View
    {
        $entity = $this->find($entityId);
        $entity->load(['revisions', 'confirmations']);
        $isPublished = $entity->isPublished();
        $profile = $isPublished ? $entity->publishedProfile() : $entity->draftProfile();
        $node = $this->projector->node($entity->kind, $profile, $this->entityUrl($entity), $this->homeUrl($entity->site_id));

        return view('admin.local-entities.show', [
            'pageTitle' => (string) $entity->name,
            'activeMenu' => 'local_entities',
            'adminSiteName' => AdminWeb::siteName(),
            'entity' => $entity,
            'audit' => (array) $entity->last_audit_json,
            'revisions' => $entity->revisions->take(10),
            'profile' => $profile,
            'profileSource' => $isPublished ? 'published' : 'draft',
            'publicUrl' => $isPublished ? $this->entityUrl($entity) : '',
            'completeness' => LocalEntityContract::completeness($entity->kind, $profile),
            'node' => $node,
            'nodeJson' => (string) json_encode($node, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'summaryLines' => $this->projector->summaryLines($entity->kind, $profile),
            'groups' => LocalEntityContract::GROUPS,
            'grouped' => LocalEntityContract::grouped(),
            'groupLabels' => $this->groupLabels(),
            'locale' => $this->locale(),
            'sources' => LocalEntityConfirmation::sources(),
        ]);
    }

    public function publish(Request $request, int $entityId): RedirectResponse
    {
        $entity = $this->find($entityId);
        $revision = $this->service->publish($entity, $this->admin($request));
        $entity->refresh();
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.published', ['version' => $revision->version]));
    }

    public function rollback(Request $request, int $entityId): RedirectResponse
    {
        $validated = $request->validate(['revision_id' => ['required', 'integer', 'min:1']]);
        $entity = $this->find($entityId);
        $revision = LocalEntityRevision::query()
            ->where('entity_id', $entity->id)
            ->whereKey($validated['revision_id'])
            ->firstOrFail();
        $this->service->rollback($entity, $revision, $this->admin($request));
        $entity->refresh();
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.rolled_back'));
    }

    public function confirm(Request $request, int $entityId, string $group): RedirectResponse
    {
        $entity = $this->find($entityId);
        $this->service->recordConfirmation($entity, $group, $request->validate([
            'source_type' => ['required', 'string', 'in:'.implode(',', array_keys(LocalEntityConfirmation::sources()))],
            'source_ref' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]), $this->admin($request));
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.confirmed'));
    }

    public function audit(Request $request, int $entityId): RedirectResponse
    {
        $entity = $this->find($entityId);
        $result = $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.audited', [
                'score' => (int) $result['score'],
                'findings' => count($result['findings']),
            ]));
    }

    public function archive(Request $request, int $entityId): RedirectResponse
    {
        $entity = $this->find($entityId);
        $this->service->archive($entity, $this->admin($request));
        $this->runner->run($entity, $this->homeUrl($entity->site_id));

        return redirect()->route('admin.local-entities.show', ['entityId' => $entity->id])
            ->with('message', __('admin.local_entities.archived'));
    }

    public function destroy(int $entityId): RedirectResponse
    {
        $entity = $this->find($entityId);
        // 与托管站点同规则：永久删除前必须先归档。已发布实体的版本号与人工核实记录是唯一证据，
        // 少这一步就等于一个误点把审核链抹掉；归档本身已经把实体移出全部对外口径。
        if ($entity->status !== 'archived') {
            return back()->withErrors(['status' => __('admin.local_entities.delete_requires_archive')]);
        }
        LocalEntityRevision::query()->where('entity_id', $entity->id)->delete();
        LocalEntityConfirmation::query()->where('entity_id', $entity->id)->delete();
        $entity->delete();

        return redirect()->route('admin.local-entities.index')
            ->with('message', __('admin.local_entities.deleted'));
    }

    private function formView(LocalEntity $entity, bool $isEdit): View
    {
        $profile = $isEdit ? $entity->draftProfile() : [];
        $fields = [];
        foreach (LocalEntityContract::facets() as $key => $facet) {
            $fields[$this->field($key)] = $profile[$facet['group']][$key] ?? null;
        }
        $confirmations = $entity->exists
            ? $entity->confirmations()->get()->keyBy('group_key')->all()
            : [];

        return view('admin.local-entities.form', [
            'pageTitle' => $isEdit ? __('admin.local_entities.edit_title') : __('admin.local_entities.create_title'),
            'activeMenu' => 'local_entities',
            'adminSiteName' => AdminWeb::siteName(),
            'entity' => $entity,
            'isEdit' => $isEdit,
            'fields' => $fields,
            'groups' => LocalEntityContract::GROUPS,
            'grouped' => LocalEntityContract::grouped(),
            'sites' => $this->sites(),
            'kinds' => LocalEntityContract::kindLabels($this->locale()),
            'confirmations' => $confirmations,
            'sources' => LocalEntityConfirmation::sources(),
            'dayOptions' => LocalEntityValues::DAYS,
            'locale' => $this->locale(),
            'schemaTypes' => LocalEntityContract::SCHEMA_TYPES,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $base = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', LocalEntityContract::kinds())],
            'site_id' => ['nullable', 'integer', 'min:0'],
            'slug' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $input = [
            'kind' => (string) $base['kind'],
            'site_id' => (int) ($base['site_id'] ?? 0),
            'slug' => (string) ($base['slug'] ?? ''),
            'is_primary' => $request->boolean('is_primary'),
            'sort_order' => $base['sort_order'] ?? null,
        ];

        foreach (array_keys(LocalEntityContract::facets()) as $key) {
            $field = $this->field($key);
            if ($request->has($field)) {
                $input[$key] = $request->input($field);
            }
        }

        return $input;
    }

    /** @param  array<string, mixed>  $payload */
    private function preflight(string $kind, array $payload): void
    {
        $result = LocalEntityContract::normalize($kind, LocalEntityContract::facetsOnly($payload));
        if ($result['errors'] === []) {
            return;
        }
        $facets = LocalEntityContract::facets();
        $messages = [];
        foreach ($result['errors'] as $key => $code) {
            $label = isset($facets[$key]) ? LocalEntityContract::label($facets[$key], $this->locale()) : (string) $key;
            $messages[$this->field((string) $key)] = __('admin.local_entities.errors.'.$code, ['field' => $label]);
        }
        throw ValidationException::withMessages($messages);
    }

    /** @return list<array{id:int,label:string}> */
    private function sites(): array
    {
        $sites = [['id' => 0, 'label' => __('admin.local_entities.site_primary')]];
        foreach (HostedSiteProfile::query()->orderBy('hostname')->limit(50)->get(['id', 'hostname']) as $profile) {
            $sites[] = ['id' => (int) $profile->id, 'label' => (string) $profile->hostname];
        }

        return $sites;
    }

    private function find(int $entityId): LocalEntity
    {
        return LocalEntity::query()->whereKey($entityId)->firstOrFail();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return $admin;
    }

    private function field(string $key): string
    {
        return 'f_'.str_replace('.', '_', $key);
    }

    private function entityUrl(LocalEntity $entity): string
    {
        // 结构化数据的 @id/url 必须落在实体所属站点域名上，否则托管站的门店会指向主站。
        return rtrim($this->homeUrl((int) $entity->site_id), '/').'/locations/'.$entity->slug;
    }

    private function homeUrl(int $siteId): string
    {
        return $siteId === 0 ? $this->urls->home() : $this->hostedHome($siteId);
    }

    private function hostedHome(int $siteId): string
    {
        $profile = HostedSiteProfile::query()->whereKey($siteId)->with('channel')->first();
        $hostname = $profile?->hostname ?? '';

        return $hostname === '' ? $this->urls->home() : 'https://'.$hostname.'/';
    }

    private function locale(): string
    {
        return str_starts_with((string) app()->getLocale(), 'zh') ? 'zh' : 'en';
    }

    /** @return array<string, string> */
    private function groupLabels(): array
    {
        $locale = $this->locale();
        $out = [];
        foreach (LocalEntityContract::GROUPS as $key => $group) {
            $out[$key] = (string) ($group[$locale] ?? $group['zh']);
        }

        return $out;
    }
}
