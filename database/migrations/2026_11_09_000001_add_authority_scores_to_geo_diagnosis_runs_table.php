<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为 GEO 诊断添加权威性评分字段。
 *
 * 基于 Skill 三维权威性评估框架：
 * - 域名权威性 (Domain Authority)
 * - 内容结构质量 (Content Structure Quality)
 * - 引用可信度 (Citation Credibility)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('geo_diagnosis_runs', function (Blueprint $table) {
            // 权威性综合评分 (0-100)
            $table->integer('authority_score')->default(0)->after('ai_visibility_score');

            // 权威性等级 (high/medium/low)
            $table->string('authority_level', 20)->nullable()->after('authority_score');

            // 三维度子分数
            $table->integer('domain_authority_score')->default(0)->after('authority_level');
            $table->integer('content_structure_quality_score')->default(0)->after('domain_authority_score');
            $table->integer('citation_credibility_score')->default(0)->after('content_structure_quality_score');

            // 索引（与 SQL 文件对齐）
            $table->index('authority_score', 'idx_geo_diagnosis_runs_authority_score');
            $table->index('authority_level', 'idx_geo_diagnosis_runs_authority_level');
        });

        // 同步更新设置表的权重配置
        Schema::table('geo_diagnosis_settings', function (Blueprint $table) {
            $table->json('authority_weights')->nullable()->after('dimension_weights');
        });

        // 回填存量设置记录的默认权重（三维框架：域名35% + 结构35% + 引用30%）
        DB::table('geo_diagnosis_settings')
            ->whereNull('authority_weights')
            ->update([
                'authority_weights' => json_encode([
                    'domain_authority' => 0.35,
                    'content_structure_quality' => 0.35,
                    'citation_credibility' => 0.30,
                ]),
            ]);
    }

    public function down(): void
    {
        Schema::table('geo_diagnosis_runs', function (Blueprint $table) {
            $table->dropIndex('idx_geo_diagnosis_runs_authority_score');
            $table->dropIndex('idx_geo_diagnosis_runs_authority_level');
            $table->dropColumn([
                'authority_score',
                'authority_level',
                'domain_authority_score',
                'content_structure_quality_score',
                'citation_credibility_score',
            ]);
        });

        Schema::table('geo_diagnosis_settings', function (Blueprint $table) {
            $table->dropColumn('authority_weights');
        });
    }
};


