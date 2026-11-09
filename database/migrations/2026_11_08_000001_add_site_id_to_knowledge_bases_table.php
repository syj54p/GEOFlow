<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为 knowledge_bases 增加 site_id 列，支持知识库按租户隔离。
 *
 * 多租户适配 — 知识库隔离 Phase K1：
 * - site_id = NULL → 全局共享知识库（超管创建，所有租户可读）
 * - site_id = N   → 站点 N 的私有知识库
 *
 * API 面查询模式：WHERE site_id = $siteId OR site_id IS NULL
 * Admin Web 面保持超管全局视图，可选按站点筛选。
 *
 * 存量记录 site_id = NULL（遗留全局数据），无需回填。
 * knowledge_chunks 不加 site_id —— chunks 始终通过 knowledge_base_id 外键访问，
 * 隔离在 knowledge_bases 层完成即可。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->unsignedBigInteger('site_id')->nullable();
            $table->index('site_id');
            // 复合索引：API 面高频查询 (site_id = X OR site_id IS NULL) + 时间排序
            $table->index(['site_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropIndex(['site_id', 'created_at']);
            $table->dropIndex('site_id');
            $table->dropColumn('site_id');
        });
    }
};
