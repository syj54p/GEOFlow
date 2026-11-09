<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 引用验证模型
 * 
 * 存储 AI 生成内容的引用验证结果
 */
class CitationVerification extends Model
{
    use SoftDeletes;

    // 验证状态常量
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    // 验证结果常量
    public const RESULT_ACCURATE = 'accurate';
    public const RESULT_INACCURATE = 'inaccurate';
    public const RESULT_PARTIALLY_ACCURATE = 'partially_accurate';
    public const RESULT_UNREACHABLE = 'unreachable';

    // 引用类型常量
    public const TYPE_WEB = 'web';
    public const TYPE_ACADEMIC = 'academic';
    public const TYPE_OFFICIAL = 'official';
    public const TYPE_SOCIAL_MEDIA = 'social_media';
    public const TYPE_OTHER = 'other';

    protected $table = 'citation_verifications';

    protected $fillable = [
        'article_id',
        'citation_url',
        'citation_title',
        'citation_context',
        'citation_type',
        'verification_status',
        'verification_result',
        'verification_score',
        'verification_feedback',
        'verification_details',
        'llm_model',
        'retry_count',
        'verified_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'verification_score' => 'integer',
            'retry_count' => 'integer',
            'verified_at' => 'datetime',
            'verification_details' => 'array',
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
     * 获取验证状态标签
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->verification_status) {
            self::STATUS_PENDING => '待验证',
            self::STATUS_PROCESSING => '验证中',
            self::STATUS_COMPLETED => '已验证',
            self::STATUS_FAILED => '验证失败',
            default => '未知',
        };
    }

    /**
     * 获取验证结果标签
     */
    public function getResultLabelAttribute(): string
    {
        return match ($this->verification_result) {
            self::RESULT_ACCURATE => '准确',
            self::RESULT_INACCURATE => '不准确',
            self::RESULT_PARTIALLY_ACCURATE => '部分准确',
            self::RESULT_UNREACHABLE => '无法访问',
            default => '未验证',
        };
    }

    /**
     * 获取引用类型标签
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->citation_type) {
            self::TYPE_WEB => '网页',
            self::TYPE_ACADEMIC => '学术',
            self::TYPE_OFFICIAL => '官方',
            self::TYPE_SOCIAL_MEDIA => '社交媒体',
            self::TYPE_OTHER => '其他',
            default => '未知',
        };
    }

    /**
     * 获取验证状态颜色
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->verification_status) {
            self::STATUS_PENDING => 'gray',
            self::STATUS_PROCESSING => 'blue',
            self::STATUS_COMPLETED => 'green',
            self::STATUS_FAILED => 'red',
            default => 'gray',
        };
    }

    /**
     * 获取验证结果颜色
     */
    public function getResultColorAttribute(): string
    {
        return match ($this->verification_result) {
            self::RESULT_ACCURATE => 'green',
            self::RESULT_INACCURATE => 'red',
            self::RESULT_PARTIALLY_ACCURATE => 'yellow',
            self::RESULT_UNREACHABLE => 'gray',
            default => 'gray',
        };
    }

    /**
     * 作用域：按状态筛选
     */
    public function scopeOfStatus($query, string $status)
    {
        return $query->where('verification_status', $status);
    }

    /**
     * 作用域：按结果筛选
     */
    public function scopeOfResult($query, string $result)
    {
        return $query->where('verification_result', $result);
    }

    /**
     * 作用域：按文章筛选
     */
    public function scopeOfArticle($query, int $articleId)
    {
        return $query->where('article_id', $articleId);
    }

    /**
     * 作用域：待验证的引用
     */
    public function scopePending($query)
    {
        return $query->where('verification_status', self::STATUS_PENDING);
    }

    /**
     * 作用域：已验证的引用
     */
    public function scopeCompleted($query)
    {
        return $query->where('verification_status', self::STATUS_COMPLETED);
    }

    /**
     * 作用域：验证失败的引用
     */
    public function scopeFailed($query)
    {
        return $query->where('verification_status', self::STATUS_FAILED);
    }

    /**
     * 获取所有验证状态
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_PENDING => '待验证',
            self::STATUS_PROCESSING => '验证中',
            self::STATUS_COMPLETED => '已验证',
            self::STATUS_FAILED => '验证失败',
        ];
    }

    /**
     * 获取所有验证结果
     */
    public static function getResults(): array
    {
        return [
            self::RESULT_ACCURATE => '准确',
            self::RESULT_INACCURATE => '不准确',
            self::RESULT_PARTIALLY_ACCURATE => '部分准确',
            self::RESULT_UNREACHABLE => '无法访问',
        ];
    }

    /**
     * 获取所有引用类型
     */
    public static function getTypes(): array
    {
        return [
            self::TYPE_WEB => '网页',
            self::TYPE_ACADEMIC => '学术',
            self::TYPE_OFFICIAL => '官方',
            self::TYPE_SOCIAL_MEDIA => '社交媒体',
            self::TYPE_OTHER => '其他',
        ];
    }
}
