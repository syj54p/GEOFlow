<?php

namespace App\Models;

use App\Support\LocalEntity\LocalEntityContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalEntity extends Model
{
    protected $fillable = [
        'site_id', 'kind', 'name', 'slug', 'library_id', 'status', 'is_primary',
        'draft_json', 'published_json', 'published_hash', 'published_revision_id',
        'published_at', 'sort_order', 'last_audit_json', 'last_audit_at', 'created_by_admin_id', 'updated_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'site_id' => 'integer',
            'library_id' => 'integer',
            'is_primary' => 'boolean',
            'draft_json' => 'array',
            'published_json' => 'array',
            'published_revision_id' => 'integer',
            'published_at' => 'datetime',
            'sort_order' => 'integer',
            'last_audit_json' => 'array',
            'last_audit_at' => 'datetime',
        ];
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(LocalEntityRevision::class, 'entity_id')->orderByDesc('version');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(LocalEntityConfirmation::class, 'entity_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(LocalEntityRevision::class, 'published_revision_id');
    }

    public function library(): BelongsTo
    {
        return $this->belongsTo(KnowledgeFactLibrary::class, 'library_id');
    }

    /** @return array<string, array<string, mixed>> */
    public function draftProfile(): array
    {
        return (array) $this->draft_json;
    }

    /** @return array<string, array<string, mixed>> */
    public function publishedProfile(): array
    {
        return (array) $this->published_json;
    }

    /** @return array<string, LocalEntityConfirmation> */
    public function confirmationsByGroup(): array
    {
        return $this->confirmations->keyBy('group_key')->all();
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_json !== null && $this->published_json !== [];
    }

    /** 草稿与线上快照不一致：门店改了资料但没发布，是漂移的主要来源之一。 */
    public function hasUnpublishedChanges(): bool
    {
        if (! $this->isPublished()) {
            return $this->draft_json !== null && $this->draft_json !== [];
        }

        return ! hash_equals((string) $this->published_hash, self::profileHash((array) $this->draft_json));
    }

    /** @param  array<string, mixed>  $profile */
    public static function profileHash(array $profile): string
    {
        return hash('sha256', json_encode(self::canonicalProfile($profile), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * 稳定哈希：只归并键序，列表顺序必须原样保留（首个电话即权威号码、实景图与营业时段有展示顺序）。
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public static function canonicalProfile(array $profile): array
    {
        ksort($profile);
        foreach ($profile as $group => $fields) {
            if (is_array($fields)) {
                $profile[$group] = self::canonicalProfile($fields);
            }
        }

        return $profile;
    }

    /** @return array{score:int, missing_required:list<string>, missing_recommended:list<string>} */
    public function completeness(bool $publishedOnly = true): array
    {
        return LocalEntityContract::completeness($this->kind, $publishedOnly ? $this->publishedProfile() : $this->draftProfile());
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeForSite(Builder $query, int $siteId): Builder
    {
        return $query->where('site_id', $siteId);
    }

    public function scopeKind(Builder $query, string $kind): Builder
    {
        return $kind === '' ? $query : $query->where('kind', $kind);
    }

    public function routeSlug(): string
    {
        return (string) $this->slug;
    }
}
