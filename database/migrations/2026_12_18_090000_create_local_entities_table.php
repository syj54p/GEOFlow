<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_entities', function (Blueprint $table): void {
            $table->id();
            // 0 = 主站，>0 = 托管站（DistributionChannel 主键）。用 0 而非 NULL，保证 slug 唯一约束在 PG/sqlite 都生效。
            $table->unsignedInteger('site_id')->default(0);
            $table->string('kind', 32);
            $table->string('name', 190);
            $table->string('slug', 100);
            $table->unsignedBigInteger('library_id')->nullable();
            $table->string('status', 16)->default('draft');
            $table->boolean('is_primary')->default(false);
            $table->json('draft_json')->nullable();
            $table->json('published_json')->nullable();
            $table->char('published_hash', 64)->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('last_audit_json')->nullable();
            $table->timestamp('last_audit_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['site_id', 'slug']);
            $table->index(['site_id', 'kind', 'status']);
            $table->index(['status', 'is_primary']);
            $table->index('library_id');
        });

        Schema::create('local_entity_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->constrained('local_entities')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->char('snapshot_hash', 64);
            $table->json('snapshot_json');
            $table->json('quality_json')->nullable();
            $table->foreignId('published_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();

            $table->unique(['entity_id', 'version']);
            $table->index(['entity_id', 'snapshot_hash']);
        });

        Schema::create('local_entity_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->constrained('local_entities')->cascadeOnDelete();
            $table->string('group_key', 40);
            $table->string('source_type', 32);
            $table->string('source_ref', 255)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('confirmed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('confirmed_at');
            $table->timestamps();

            $table->unique(['entity_id', 'group_key']);
            $table->index(['entity_id', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_entity_confirmations');
        Schema::dropIfExists('local_entity_revisions');
        Schema::dropIfExists('local_entities');
    }
};
