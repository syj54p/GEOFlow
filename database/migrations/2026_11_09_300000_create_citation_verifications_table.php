<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 引用验证工作流表
 * 
 * 存储 AI 生成内容的引用验证结果，包括：
 * - 引用的 URL 和来源
 * - 验证状态（待验证/验证中/已验证/验证失败）
 * - 验证结果（准确/不准确/部分准确）
 * - LLM 验证评分和反馈
 * - 验证时间戳和重试次数
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citation_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('citation_url', 2048)->comment('引用来源 URL');
            $table->string('citation_title', 500)->nullable()->comment('引用标题');
            $table->text('citation_context')->nullable()->comment('引用上下文（文章中使用该引用的段落）');
            $table->string('citation_type', 50)->default('web')->comment('引用类型：web, academic, official, social_media, other');
            
            // 验证状态
            $table->string('verification_status', 20)->default('pending')->comment('验证状态：pending, processing, completed, failed');
            $table->string('verification_result', 20)->nullable()->comment('验证结果：accurate, inaccurate, partially_accurate, unreachable');
            $table->integer('verification_score')->nullable()->comment('验证评分 0-100');
            $table->text('verification_feedback')->nullable()->comment('LLM 验证反馈');
            $table->text('verification_details')->nullable()->comment('验证详情（JSON）');
            
            // LLM 验证信息
            $table->string('llm_model', 100)->nullable()->comment('使用的 LLM 模型');
            $table->integer('retry_count')->default(0)->comment('重试次数');
            $table->timestamp('verified_at')->nullable()->comment('验证完成时间');
            $table->text('error_message')->nullable()->comment('错误信息');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 索引
            $table->index(['article_id', 'verification_status']);
            $table->index('verification_result');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citation_verifications');
    }
};
