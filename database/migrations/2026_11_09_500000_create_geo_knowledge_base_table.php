<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_knowledge_base', function (Blueprint $table) {
            $table->id();
            $table->string('title', 500);
            $table->text('content');
            $table->string('category', 50)->default('geo_rule');
            $table->string('tags', 1000)->nullable();
            $table->string('source_type', 30)->default('manual');
            $table->integer('confidence')->default(80);
            $table->string('source_url', 1000)->nullable();
            $table->string('related_keywords', 2000)->nullable();
            $table->integer('usage_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['category', 'is_active']);
            $table->index(['source_type', 'is_active']);
            $table->index('confidence');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_knowledge_base');
    }
};
