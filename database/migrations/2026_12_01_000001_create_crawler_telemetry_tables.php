<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crawler_servers', function (Blueprint $table): void {
            $table->id();
            $table->string('server_code', 64)->unique();
            $table->string('name', 120);
            $table->string('environment', 32)->default('linux_baota');
            $table->string('ip_hint', 64)->nullable();
            $table->string('ingest_token_hash', 64)->unique();
            $table->string('token_prefix', 16)->default('');
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->unsignedInteger('last_batch_events')->default(0);
            $table->unsignedBigInteger('total_events_ingested')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crawler_monitored_sites', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id')->nullable()->index();
            $table->string('customer_name', 120);
            $table->string('primary_domain', 255)->unique();
            $table->json('domain_aliases')->nullable();
            $table->boolean('strip_query_params')->default(true);
            $table->string('status', 20)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crawler_events_raw', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained('crawler_servers')->cascadeOnDelete();
            $table->foreignId('monitored_site_id')->nullable()->constrained('crawler_monitored_sites')->nullOnDelete();
            $table->timestamp('event_at')->index();
            $table->date('stat_date')->index();
            $table->string('host', 255)->index();
            $table->string('server_name', 255)->nullable();
            $table->string('ip', 64)->index();
            $table->string('bot_name', 64)->index();
            $table->string('bot_category', 32)->index();
            $table->string('method', 16)->default('GET');
            $table->string('path_clean', 1024)->default('/');
            $table->string('path_hash', 64)->index();
            $table->unsignedSmallInteger('status_code')->default(200)->index();
            $table->unsignedBigInteger('bytes_sent')->default(0);
            $table->unsignedInteger('request_time_ms')->default(0);
            $table->string('user_agent', 512)->nullable();
            $table->string('ua_hash', 64)->index();
            $table->boolean('is_unmatched')->default(false)->index();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['monitored_site_id', 'stat_date'], 'idx_crawler_raw_site_date');
            $table->index(['is_unmatched', 'stat_date'], 'idx_crawler_raw_unmatched_date');
            $table->index(['server_id', 'event_at'], 'idx_crawler_raw_server_event');
        });

        Schema::create('crawler_daily_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monitored_site_id')->constrained('crawler_monitored_sites')->cascadeOnDelete();
            $table->date('stat_date');
            $table->string('bot_name', 64);
            $table->string('bot_category', 32);
            $table->unsignedBigInteger('request_count')->default(0);
            $table->unsignedBigInteger('bytes_sent_total')->default(0);
            $table->unsignedBigInteger('request_time_ms_total')->default(0);
            $table->unsignedBigInteger('status_2xx_count')->default(0);
            $table->unsignedBigInteger('status_3xx_count')->default(0);
            $table->unsignedBigInteger('status_4xx_count')->default(0);
            $table->unsignedBigInteger('status_5xx_count')->default(0);
            $table->unsignedBigInteger('robots_txt_hits')->default(0);
            $table->timestamps();

            $table->unique(
                ['monitored_site_id', 'stat_date', 'bot_name', 'bot_category'],
                'uniq_crawler_daily_stats_dim'
            );
            $table->index(['stat_date', 'bot_category'], 'idx_crawler_daily_stats_date_cat');
        });

        Schema::create('crawler_daily_top_urls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monitored_site_id')->constrained('crawler_monitored_sites')->cascadeOnDelete();
            $table->date('stat_date');
            $table->string('path_hash', 64);
            $table->string('path_clean', 1024);
            $table->unsignedBigInteger('request_count')->default(0);
            $table->unsignedBigInteger('live_rag_count')->default(0);
            $table->unsignedBigInteger('search_index_count')->default(0);
            $table->unsignedBigInteger('training_count')->default(0);
            $table->unsignedBigInteger('bytes_sent_total')->default(0);
            $table->unsignedBigInteger('error_count')->default(0);
            $table->string('last_bot_name', 64)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['monitored_site_id', 'stat_date', 'path_hash'],
                'uniq_crawler_daily_top_urls_dim'
            );
            $table->index(['monitored_site_id', 'stat_date', 'request_count'], 'idx_crawler_top_urls_site_date_req');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawler_daily_top_urls');
        Schema::dropIfExists('crawler_daily_stats');
        Schema::dropIfExists('crawler_events_raw');
        Schema::dropIfExists('crawler_monitored_sites');
        Schema::dropIfExists('crawler_servers');
    }
};
