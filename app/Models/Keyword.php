<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Keyword extends Model
{
    // 关键词类型常量
    public const TYPE_CORE_HIGH_FREQ = 'core_high_freq';        // 核心高频词
    public const TYPE_LONG_TAIL_QUESTION = 'long_tail_question'; // 长尾问题词
    public const TYPE_COMPETITOR_COMPARE = 'competitor_compare'; // 竞品对比词

    // 意图类型常量
    public const INTENT_INFORMATIONAL = 'informational';      // 信息型
    public const INTENT_NAVIGATIONAL = 'navigational';        // 导航型
    public const INTENT_TRANSACTIONAL = 'transactional';      // 交易型
    public const INTENT_INVESTIGATIONAL = 'investigational';  // 调查型

    public const UPDATED_AT = null;

    protected $table = 'keywords';

    protected $fillable = [
        'library_id',
        'keyword',
        'keyword_type',
        'intent_type',
        'search_volume',
        'intent_match',
        'ai_citation_potential',
        'content_feasibility',
        'priority_score',
        'source_keyword',
        'ai_expanded_at',
        'used_count',
        'usage_count',
    ];

    protected function casts(): array
    {
        return [
            'library_id' => 'integer',
            'search_volume' => 'integer',
            'intent_match' => 'integer',
            'ai_citation_potential' => 'integer',
            'content_feasibility' => 'integer',
            'priority_score' => 'integer',
            'ai_expanded_at' => 'datetime',
            'used_count' => 'integer',
            'usage_count' => 'integer',
        ];
    }

    public function library(): BelongsTo
    {
        return $this->belongsTo(KeywordLibrary::class, 'library_id');
    }
}
