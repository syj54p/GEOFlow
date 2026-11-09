<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 内容模板模型
 * 
 * 支持 6 种标准内容模板：
 * 1. product_review - 产品评测
 * 2. buying_guide - 选购指南
 * 3. comparison - 对比分析
 * 4. tutorial - 教程指南
 * 5. faq - FAQ
 * 6. deep_analysis - 深度分析
 */
class ContentTemplate extends Model
{
    use SoftDeletes;

    // 模板类型常量
    public const TYPE_PRODUCT_REVIEW = 'product_review';
    public const TYPE_BUYING_GUIDE = 'buying_guide';
    public const TYPE_COMPARISON = 'comparison';
    public const TYPE_TUTORIAL = 'tutorial';
    public const TYPE_FAQ = 'faq';
    public const TYPE_DEEP_ANALYSIS = 'deep_analysis';

    protected $table = 'content_templates';

    protected $fillable = [
        'name',
        'type',
        'description',
        'icon',
        'structure',
        'geo_optimization_rules',
        'quality_criteria',
        'prompt_template',
        'prompt_variables',
        'usage_count',
        'success_rate',
        'last_used_at',
        'is_system',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'structure' => 'array',
            'geo_optimization_rules' => 'array',
            'quality_criteria' => 'array',
            'prompt_variables' => 'array',
            'usage_count' => 'integer',
            'success_rate' => 'integer',
            'last_used_at' => 'datetime',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * 获取模板类型标签
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_PRODUCT_REVIEW => '产品评测',
            self::TYPE_BUYING_GUIDE => '选购指南',
            self::TYPE_COMPARISON => '对比分析',
            self::TYPE_TUTORIAL => '教程指南',
            self::TYPE_FAQ => 'FAQ',
            self::TYPE_DEEP_ANALYSIS => '深度分析',
            default => '未知类型',
        };
    }

    /**
     * 获取模板类型颜色
     */
    public function getTypeColorAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_PRODUCT_REVIEW => 'blue',
            self::TYPE_BUYING_GUIDE => 'green',
            self::TYPE_COMPARISON => 'purple',
            self::TYPE_TUTORIAL => 'orange',
            self::TYPE_FAQ => 'yellow',
            self::TYPE_DEEP_ANALYSIS => 'red',
            default => 'gray',
        };
    }

    /**
     * 增加使用次数
     */
    public function incrementUsage(bool $success = true): void
    {
        $oldCount = $this->usage_count;
        $oldRate = $this->success_rate;
        
        if ($success) {
            // 更新成功率（简单移动平均）
            $newRate = ($oldRate * $oldCount + 100) / ($oldCount + 1);
        } else {
            $newRate = ($oldRate * $oldCount) / ($oldCount + 1);
        }
        
        $this->update([
            'usage_count' => $oldCount + 1,
            'success_rate' => (int) round($newRate),
            'last_used_at' => now(),
        ]);
    }

    /**
     * 获取所有启用的模板
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * 获取系统内置模板
     */
    public function scopeSystem($query)
    {
        return $query->where('is_system', true);
    }

    /**
     * 按类型筛选
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * 按使用次数排序
     */
    public function scopePopular($query)
    {
        return $query->orderByDesc('usage_count');
    }

    /**
     * 获取所有类型标签
     */
    public static function getTypeLabels(): array
    {
        return [
            self::TYPE_PRODUCT_REVIEW => '产品评测',
            self::TYPE_BUYING_GUIDE => '选购指南',
            self::TYPE_COMPARISON => '对比分析',
            self::TYPE_TUTORIAL => '教程指南',
            self::TYPE_FAQ => 'FAQ',
            self::TYPE_DEEP_ANALYSIS => '深度分析',
        ];
    }
}
