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
        Schema::create('content_templates', function (Blueprint $table): void {
            $table->id();
            
            // 基础信息
            $table->string('name', 100)->comment('模板名称');
            $table->string('type', 50)->comment('模板类型：product_review/buying_guide/comparison/tutorial/faq/deep_analysis');
            $table->text('description')->nullable()->comment('模板描述');
            $table->string('icon', 50)->nullable()->comment('图标名称（Lucide icon）');
            
            // 结构定义（JSONB）
            $table->json('structure')->comment('模板结构定义，包含章节、元素要求');
            $table->json('geo_optimization_rules')->nullable()->comment('GEO优化规则：数据密度、引用格式、权威性构建');
            $table->json('quality_criteria')->nullable()->comment('质量校验标准：必填元素、字数要求、结构完整性');
            
            // 提示词模板
            $table->text('prompt_template')->nullable()->comment('AI生成提示词模板');
            $table->json('prompt_variables')->nullable()->comment('提示词变量定义');
            
            // 使用统计
            $table->unsignedInteger('usage_count')->default(0)->comment('使用次数');
            $table->unsignedInteger('success_rate')->default(0)->comment('成功率（0-100）');
            $table->timestamp('last_used_at')->nullable()->comment('最后使用时间');
            
            // 系统标识
            $table->boolean('is_system')->default(false)->comment('是否系统内置模板');
            $table->boolean('is_active')->default(true)->comment('是否启用');
            $table->unsignedSmallInteger('sort_order')->default(0)->comment('排序权重');
            
            // 关联
            $table->unsignedBigInteger('created_by')->nullable()->comment('创建者ID');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('更新者ID');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 索引
            $table->index(['type', 'is_active'], 'idx_templates_type_active');
            $table->index(['is_system', 'sort_order'], 'idx_templates_system_order');
            $table->index('usage_count', 'idx_templates_usage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_templates');
    }
};
