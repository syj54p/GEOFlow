<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GeoKnowledge extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'geo_knowledge_base';

    protected $fillable = [
        'title',
        'content',
        'category',
        'tags',
        'source_type',
        'confidence',
        'source_url',
        'related_keywords',
        'usage_count',
        'last_used_at',
        'is_active',
    ];

    protected $casts = [
        'confidence' => 'integer',
        'usage_count' => 'integer',
        'last_used_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    // Category constants
    public const CATEGORY_GEO_RULE = 'geo_rule';
    public const CATEGORY_BEST_PRACTICE = 'best_practice';
    public const CATEGORY_CITATION_PATTERN = 'citation_pattern';
    public const CATEGORY_INDUSTRY_KNOWLEDGE = 'industry_knowledge';
    public const CATEGORY_OPTIMIZATION_TIP = 'optimization_tip';
    public const CATEGORY_QUALITY_STANDARD = 'quality_standard';

    // Source type constants
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AI_GENERATED = 'ai_generated';
    public const SOURCE_IMPORTED = 'imported';
    public const SOURCE_EXTRACTED = 'extracted';

    /**
     * Get category labels
     */
    public static function getCategoryLabels(): array
    {
        return [
            self::CATEGORY_GEO_RULE => 'GEO 规则',
            self::CATEGORY_BEST_PRACTICE => '最佳实践',
            self::CATEGORY_CITATION_PATTERN => '引用模式',
            self::CATEGORY_INDUSTRY_KNOWLEDGE => '行业知识',
            self::CATEGORY_OPTIMIZATION_TIP => '优化建议',
            self::CATEGORY_QUALITY_STANDARD => '质量标准',
        ];
    }

    /**
     * Get source type labels
     */
    public static function getSourceTypeLabels(): array
    {
        return [
            self::SOURCE_MANUAL => '人工录入',
            self::SOURCE_AI_GENERATED => 'AI 生成',
            self::SOURCE_IMPORTED => '外部导入',
            self::SOURCE_EXTRACTED => '自动提取',
        ];
    }

    /**
     * Get category label accessor
     */
    public function getCategoryLabelAttribute(): string
    {
        $labels = self::getCategoryLabels();
        return $labels[$this->category] ?? $this->category;
    }

    /**
     * Get source type label accessor
     */
    public function getSourceTypeLabelAttribute(): string
    {
        $labels = self::getSourceTypeLabels();
        return $labels[$this->source_type] ?? $this->source_type;
    }

    /**
     * Get tags as array
     */
    public function getTagsArrayAttribute(): array
    {
        if (empty($this->tags)) {
            return [];
        }
        return array_map('trim', explode(',', $this->tags));
    }

    /**
     * Get related keywords as array
     */
    public function getRelatedKeywordsArrayAttribute(): array
    {
        if (empty($this->related_keywords)) {
            return [];
        }
        return array_map('trim', explode(',', $this->related_keywords));
    }

    /**
     * Scope: active entries
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: by category
     */
    public function scopeOfCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope: by source type
     */
    public function scopeOfSourceType($query, string $sourceType)
    {
        return $query->where('source_type', $sourceType);
    }

    /**
     * Scope: minimum confidence
     */
    public function scopeWithMinConfidence($query, int $minConfidence)
    {
        return $query->where('confidence', '>=', $minConfidence);
    }

    /**
     * Increment usage count
     */
    public function incrementUsage(): void
    {
        $this->update([
            'usage_count' => $this->usage_count + 1,
            'last_used_at' => now(),
        ]);
    }
}
