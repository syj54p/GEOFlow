<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('keywords', function (Blueprint $table): void {
            // 关键词类型：core_high_freq(核心高频词) / long_tail_question(长尾问题词) / competitor_compare(竞品对比词)
            $table->string('keyword_type', 30)->nullable()->after('keyword');
            
            // 意图类型：informational(信息型) / navigational(导航型) / transactional(交易型) / investigational(调查型)
            $table->string('intent_type', 30)->nullable()->after('keyword_type');
            
            // 评分字段（0-100）
            $table->unsignedSmallInteger('search_volume')->nullable()->after('intent_type')->comment('搜索量评分 0-100');
            $table->unsignedSmallInteger('intent_match')->nullable()->after('search_volume')->comment('意图匹配度评分 0-100');
            $table->unsignedSmallInteger('ai_citation_potential')->nullable()->after('intent_match')->comment('AI引用潜力评分 0-100');
            $table->unsignedSmallInteger('content_feasibility')->nullable()->after('ai_citation_potential')->comment('内容可行性评分 0-100');
            
            // 综合优先级评分（加权计算）
            $table->unsignedSmallInteger('priority_score')->nullable()->after('content_feasibility')->comment('优先级综合评分 0-100');
            
            // AI 拓展元数据
            $table->string('source_keyword', 255)->nullable()->after('priority_score')->comment('拓展来源关键词');
            $table->timestamp('ai_expanded_at')->nullable()->after('source_keyword')->comment('AI拓展时间');
            
            // 索引
            $table->index(['library_id', 'keyword_type'], 'idx_keywords_library_type');
            $table->index('priority_score', 'idx_keywords_priority_score');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('keywords', function (Blueprint $table): void {
            $table->dropIndex(['library_id', 'keyword_type']);
            $table->dropIndex('priority_score');
            
            $table->dropColumn([
                'keyword_type',
                'intent_type',
                'search_volume',
                'intent_match',
                'ai_citation_potential',
                'content_feasibility',
                'priority_score',
                'source_keyword',
                'ai_expanded_at',
            ]);
        });
    }
};
