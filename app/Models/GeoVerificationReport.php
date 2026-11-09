<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * GEO 验证报告模型
 * 
 * 存储文章的 GEO 验证报告
 */
class GeoVerificationReport extends Model
{
    use SoftDeletes;

    // 报告状态常量
    public const STATUS_PENDING = 'pending';
    public const STATUS_GENERATING = 'generating';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $table = 'geo_verification_reports';

    protected $fillable = [
        'article_id',
        'status',
        'generated_at',
        'total_citations',
        'accurate_citations',
        'inaccurate_citations',
        'partially_accurate_citations',
        'unreachable_citations',
        'failed_verifications',
        'average_citation_score',
        'content_quality_score',
        'geo_optimization_score',
        'overall_score',
        'summary',
        'citation_analysis',
        'quality_analysis',
        'recommendations',
        'report_html',
        'generated_by',
        'report_version',
        'generation_time_ms',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'citation_analysis' => 'array',
            'quality_analysis' => 'array',
            'recommendations' => 'array',
            'generation_time_ms' => 'integer',
        ];
    }

    /**
     * 关联文章
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * 获取状态标签
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => '待生成',
            self::STATUS_GENERATING => '生成中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_FAILED => '生成失败',
            default => '未知',
        };
    }

    /**
     * 获取状态颜色
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'gray',
            self::STATUS_GENERATING => 'blue',
            self::STATUS_COMPLETED => 'green',
            self::STATUS_FAILED => 'red',
            default => 'gray',
        };
    }

    /**
     * 获取综合评分等级
     */
    public function getScoreGradeAttribute(): string
    {
        if ($this->overall_score === null) {
            return '未评分';
        }

        if ($this->overall_score >= 90) {
            return '优秀';
        } elseif ($this->overall_score >= 75) {
            return '良好';
        } elseif ($this->overall_score >= 60) {
            return '及格';
        } else {
            return '需改进';
        }
    }

    /**
     * 获取评分颜色
     */
    public function getScoreColorAttribute(): string
    {
        if ($this->overall_score === null) {
            return 'gray';
        }

        if ($this->overall_score >= 90) {
            return 'green';
        } elseif ($this->overall_score >= 75) {
            return 'blue';
        } elseif ($this->overall_score >= 60) {
            return 'yellow';
        } else {
            return 'red';
        }
    }

    /**
     * 作用域：按状态筛选
     */
    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * 作用域：按文章筛选
     */
    public function scopeOfArticle($query, int $articleId)
    {
        return $query->where('article_id', $articleId);
    }

    /**
     * 作用域：已完成的报告
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    /**
     * 作用域：按最低评分筛选
     */
    public function scopeByScore($query, int $minScore = 0)
    {
        return $query->where('overall_score', '>=', $minScore)->orderByDesc('overall_score');
    }

    /**
     * 获取所有状态
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_PENDING => '待生成',
            self::STATUS_GENERATING => '生成中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_FAILED => '生成失败',
        ];
    }

    /**
     * 计算综合评分
     */
    public function calculateOverallScore(): int
    {
        $scores = [];

        if ($this->average_citation_score > 0) {
            $scores[] = $this->average_citation_score;
        }

        if ($this->content_quality_score !== null) {
            $scores[] = $this->content_quality_score;
        }

        if ($this->geo_optimization_score !== null) {
            $scores[] = $this->geo_optimization_score;
        }

        if (empty($scores)) {
            return 0;
        }

        return (int) round(array_sum($scores) / count($scores));
    }
}
