<?php

declare(strict_types=1);

namespace App\Services\LocalEntity;

use App\Models\Admin;
use App\Models\LocalEntity;
use App\Models\LocalEntityConfirmation;
use App\Models\LocalEntityRevision;
use App\Support\LocalEntity\LocalEntityContract;
use App\Support\LocalEntity\LocalEntityValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 实体主数据的写入与发布：草稿可残缺，发布必须过闸。
 */
final class LocalEntityService
{
    public function __construct(
        private readonly EntityConsistencyAuditor $auditor,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, Admin $admin, int $siteId = 0): LocalEntity
    {
        $kind = $this->kind($input);

        return DB::transaction(function () use ($input, $admin, $siteId, $kind): LocalEntity {
            $normalized = $this->normalizeOrFail($kind, $input);
            $slug = $this->uniqueSlug($siteId, (string) ($input['slug'] ?? ''), (string) $normalized['profile']['identity']['identity.name']);
            $entity = LocalEntity::create([
                'site_id' => $siteId,
                'kind' => $kind,
                'name' => (string) $normalized['profile']['identity']['identity.name'],
                'slug' => $slug,
                'library_id' => LocalEntityValues::integer($input['library_id'] ?? null, 1) ?: null,
                'status' => 'draft',
                'is_primary' => false,
                'draft_json' => $normalized['profile'],
                'sort_order' => LocalEntityValues::integer($input['sort_order'] ?? null, 0, 9999) ?? 0,
                'created_by_admin_id' => $admin->id,
                'updated_by_admin_id' => $admin->id,
            ]);
            $this->applyPrimary($entity, (bool) ($input['is_primary'] ?? false));

            return $entity->refresh();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(LocalEntity $entity, array $input, Admin $admin): LocalEntity
    {
        $kind = array_key_exists('kind', $input) ? $this->kind($input) : $entity->kind;

        return DB::transaction(function () use ($entity, $input, $admin, $kind): LocalEntity {
            $normalized = $this->normalizeOrFail($kind, $input);
            $entity->kind = $kind;
            $entity->name = (string) $normalized['profile']['identity']['identity.name'];
            $entity->draft_json = $normalized['profile'];
            $entity->library_id = array_key_exists('library_id', $input)
                ? (LocalEntityValues::integer($input['library_id'] ?? null, 1) ?: null)
                : $entity->library_id;
            $entity->sort_order = LocalEntityValues::integer($input['sort_order'] ?? null, 0, 9999) ?? $entity->sort_order;
            $entity->updated_by_admin_id = $admin->id;
            if (! $entity->isPublished()) {
                $entity->status = 'draft';
            }
            $entity->save();
            $this->applyPrimary($entity, (bool) ($input['is_primary'] ?? $entity->is_primary));

            return $entity->refresh();
        }, 3);
    }

    /**
     * 发布闸：必填缺失或没有核实记录的分组直接拒绝，避免把半成品 NAP 推到线上。
     */
    public function publish(LocalEntity $entity, Admin $admin): LocalEntityRevision
    {
        return DB::transaction(function () use ($entity, $admin): LocalEntityRevision {
            $locked = LocalEntity::query()->whereKey($entity->getKey())->lockForUpdate()->firstOrFail();
            $profile = (array) $locked->draft_json;
            $completeness = LocalEntityContract::completeness($locked->kind, $profile);
            if ($completeness['missing_required'] !== []) {
                $messages = [];
                foreach ($completeness['missing_required'] as $key) {
                    $messages[$key] = 'local_entity_publish_required';
                }
                throw ValidationException::withMessages($messages);
            }
            $hash = LocalEntity::profileHash($profile);
            if ($hash === (string) $locked->published_hash) {
                // 内容未变时重复发布不再产生新版本，避免连点提交把版本历史灌满空版本。
                $current = $locked->publishedRevision;
                if ($current !== null) {
                    $entity->setRawAttributes($locked->getAttributes(), true);

                    return $current;
                }
            }
            $version = ((int) $locked->revisions()->max('version')) + 1;
            $revision = $locked->revisions()->create([
                'version' => $version,
                'snapshot_hash' => $hash,
                'snapshot_json' => $profile,
                'quality_json' => $this->qualitySnapshot($locked, $profile),
                'published_by_admin_id' => $admin->id,
                'published_at' => now(),
            ]);
            $locked->forceFill([
                'status' => 'published',
                'published_json' => $profile,
                'published_hash' => $hash,
                'published_revision_id' => $revision->id,
                'published_at' => now(),
                'updated_by_admin_id' => $admin->id,
            ])->save();
            $entity->setRawAttributes($locked->getAttributes(), true);

            return $revision;
        }, 3);
    }

    /** 回滚不是删版本，而是把历史快照重新发布为新版本，保持可追溯。 */
    public function rollback(LocalEntity $entity, LocalEntityRevision $revision, Admin $admin): LocalEntityRevision
    {
        abort_unless((int) $revision->entity_id === (int) $entity->id, 404);

        return DB::transaction(function () use ($entity, $revision, $admin): LocalEntityRevision {
            $locked = LocalEntity::query()->whereKey($entity->getKey())->lockForUpdate()->firstOrFail();
            $profile = (array) $revision->snapshot_json;
            $hash = LocalEntity::profileHash($profile);
            $new = $locked->revisions()->create([
                'version' => ((int) $locked->revisions()->max('version')) + 1,
                'snapshot_hash' => $hash,
                'snapshot_json' => $profile,
                'quality_json' => $this->qualitySnapshot($locked, $profile),
                'published_by_admin_id' => $admin->id,
                'published_at' => now(),
            ]);
            $locked->forceFill([
                'status' => 'published',
                'name' => (string) ($profile['identity']['identity.name'] ?? $locked->name),
                'draft_json' => $profile,
                'published_json' => $profile,
                'published_hash' => $hash,
                'published_revision_id' => $new->id,
                'published_at' => now(),
                'updated_by_admin_id' => $admin->id,
            ])->save();
            $entity->setRawAttributes($locked->getAttributes(), true);

            return $new;
        }, 3);
    }

    /** 归档是可逆下架：状态离开发布集，版本与人工核实记录全部保留，供后续复核或恢复。 */
    public function archive(LocalEntity $entity, Admin $admin): LocalEntity
    {
        return DB::transaction(function () use ($entity, $admin): LocalEntity {
            // 与发布、回滚同一把行锁：否则并发归档会把刚发布出去的版本状态覆盖回 archived。
            $locked = LocalEntity::query()->whereKey($entity->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'status' => 'archived',
                'is_primary' => false,
                'updated_by_admin_id' => $admin->id,
            ])->save();
            $entity->setRawAttributes($locked->getAttributes(), true);

            return $entity;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function recordConfirmation(LocalEntity $entity, string $group, array $input, Admin $admin): LocalEntityConfirmation
    {
        if (! isset(LocalEntityContract::GROUPS[$group])) {
            throw ValidationException::withMessages(['group' => 'local_entity_group_unknown']);
        }
        $source = (string) ($input['source_type'] ?? '');
        if (! isset(LocalEntityConfirmation::SOURCES[$source])) {
            throw ValidationException::withMessages(['source_type' => 'local_entity_source_unknown']);
        }

        return LocalEntityConfirmation::updateOrCreate(
            ['entity_id' => $entity->id, 'group_key' => $group],
            [
                'source_type' => $source,
                'source_ref' => LocalEntityValues::text($input['source_ref'] ?? '', 255),
                'note' => LocalEntityValues::paragraph($input['note'] ?? '', 1000),
                'confirmed_by_admin_id' => $admin->id,
                'confirmed_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{profile: array<string, array<string, mixed>>, warnings: list<string>}
     */
    private function normalizeOrFail(string $kind, array $input): array
    {
        $result = LocalEntityContract::normalize($kind, $this->facetInput($input));
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages($result['errors']);
        }

        return ['profile' => $result['profile'], 'warnings' => $result['warnings']];
    }

    /** @param  array<string, mixed>  $input @return array<string, mixed> */
    private function facetInput(array $input): array
    {
        $facets = array_keys(LocalEntityContract::facets());
        $out = [];
        foreach ($facets as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = $input[$key];
            }
        }
        foreach ((array) ($input['profile'] ?? []) as $group => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            foreach ($fields as $key => $value) {
                if (in_array((string) $key, $facets, true)) {
                    $out[(string) $key] = $value;
                }
            }
        }

        return LocalEntityContract::facetsOnly($out);
    }

    /** @param  array<string, mixed>  $input */
    private function kind(array $input): string
    {
        $kind = (string) ($input['kind'] ?? LocalEntityContract::KIND_STORE);
        if (! LocalEntityContract::isKind($kind)) {
            throw ValidationException::withMessages(['kind' => 'local_entity_kind_invalid']);
        }

        return $kind;
    }

    private function uniqueSlug(int $siteId, string $requested, string $name): string
    {
        $requestedSlug = LocalEntityValues::slug($requested);
        if ($requestedSlug !== null
            && LocalEntity::query()->where('site_id', $siteId)->where('slug', $requestedSlug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'local_entity_slug_taken']);
        }
        $slug = $requestedSlug
            ?? LocalEntityValues::slug($name)
            ?? 'loc-'.substr(hash('sha256', $name.microtime(true)), 0, 10);
        $base = $slug;
        $suffix = 2;
        while (LocalEntity::query()->where('site_id', $siteId)->where('slug', $slug)->exists()) {
            $slug = substr($base, 0, 90).'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function applyPrimary(LocalEntity $entity, bool $isPrimary): void
    {
        if (! $isPrimary) {
            if (! $entity->is_primary && ! LocalEntity::query()->where('site_id', $entity->site_id)->where('is_primary', true)->exists()) {
                $entity->forceFill(['is_primary' => true])->save();
            }

            return;
        }
        LocalEntity::query()->where('site_id', $entity->site_id)->whereKeyNot($entity->getKey())->update(['is_primary' => false]);
        if (! $entity->is_primary) {
            $entity->forceFill(['is_primary' => true])->save();
        }
    }

    /** @return array<string, mixed> */
    private function qualitySnapshot(LocalEntity $entity, array $profile): array
    {
        $completeness = LocalEntityContract::completeness($entity->kind, $profile);

        return [
            'completeness' => $completeness['score'],
            'missing_required' => $completeness['missing_required'],
            'missing_recommended' => $completeness['missing_recommended'],
            'captured_at' => now()->toIso8601String(),
        ];
    }
}
