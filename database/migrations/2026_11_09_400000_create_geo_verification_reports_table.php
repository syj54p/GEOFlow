<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEO 验证报告表
 * 
 * 存储文章的 GEO 验证报告，包括：
 * - 引用验证统计
 * - 内容质量评分
 * - GEO 优化建议
 * - 报告生成时间和状态
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_verification_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            
            // 报告状态
            $table->string('status', 20)->default('pending')->comment('报告状态：pending, generating, completed, failed');
            $table->timestamp('generated_at')->nullable()->comment('报告生成时间');
            
            // 引用验证统计
            $table->integer('total_citations')->default(0)->comment('总引用数');
            $table->integer('accurate_citations')->default(0)->comment('准确引用数');
            $table->integer('inaccurate_citations')->default(0)->comment('不准确引用数');
            $table->integer('partially_accurate_citations')->default(0)->comment('部分准确引用数');
            $table->integer('unreachable_citations')->default(0)->comment('无法访问引用数');
            $table->integer('failed_verifications')->default(0)->comment('验证失败数');
            $table->integer('average_citation_score')->default(0)->comment('平均引用评分');
            
            // 内容质量评分
            $table->integer('content_quality_score')->nullable()->comment('内容质量评分 0-100');
            $table->integer('geo_optimization_score')->nullable()->comment('GEO 优化评分 0-100');
            $table->integer('overall_score')->nullable()->comment('综合评分 0-100');
            
            // 报告内容
            $table->text('summary')->nullable()->comment('报告摘要');
            $table->json('citation_analysis')->nullable()->comment('引用分析详情');
            $table->json('quality_analysis')->nullable()->comment('质量分析详情');
            $table->json('recommendations')->nullable()->comment('优化建议');
            $table->text('report_html')->nullable()->comment('报告 HTML 内容');
            
            // 元数据
            $table->string('generated_by', 100)->nullable()->comment('生成者');
            $table->string('report_version', 20)->default('1.0')->comment('报告版本');
            $table->integer('generation_time_ms')->nullable()->comment('生成耗时（毫秒）');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 索引
            $table->index(['article_id', 'status']);
            $table->index('generated_at');
            $table->index('overall_score');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_verification_reports');
    }
};
