<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 多数据源接入与数据治理基础表。
 *
 * 分层：
 *   data_sources         数据源目录（授权、覆盖、接入状态）
 *   import_runs          每次采集/导入/标准化运行记录
 *   raw_records          外部原始记录（先落原始层，不直接覆盖正式数据）
 *   external_entity_maps 外部 ID ↔ 内部实体映射（跨源去重）
 *   merge_candidates     待合并实体审核队列
 *   coverage_snapshots   覆盖率快照（年份/地区/主题）
 *
 * 设计原则：全部为新增表，不修改、不删除已有历史数据表。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('data_sources')) {
            Schema::create('data_sources', function (Blueprint $table) {
                $table->id();
                $table->string('key', 80)->unique()->comment('稳定标识，如 wikidata');
                $table->string('name', 160);
                $table->string('institution', 160)->nullable();
                $table->string('homepage_url', 500)->nullable();
                $table->string('api_url', 500)->nullable();
                $table->text('data_description')->nullable();
                $table->string('time_coverage', 160)->nullable();
                $table->string('geo_coverage', 160)->nullable();
                $table->string('update_frequency', 80)->nullable();
                $table->string('data_format', 120)->nullable();
                $table->string('access_method', 160)->nullable();
                $table->string('license', 200)->nullable();
                $table->string('license_url', 500)->nullable();
                $table->boolean('commercial_use_allowed')->nullable();
                $table->boolean('attribution_required')->default(false);
                $table->string('status', 30)->default('planned')->comment('planned/connected/blocked/license_review/paused');
                $table->timestamp('last_synced_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index('status');
            });
        }

        if (!Schema::hasTable('import_runs')) {
            Schema::create('import_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('data_source_id')->nullable()->constrained('data_sources')->nullOnDelete();
                $table->string('command', 120);
                $table->string('status', 20)->default('running')->comment('running/success/failed/partial');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->json('stats')->nullable();
                $table->text('error_message')->nullable();
                $table->string('triggered_by', 60)->default('cli');
                $table->timestamps();

                $table->index(['data_source_id', 'status']);
            });
        }

        if (!Schema::hasTable('raw_records')) {
            Schema::create('raw_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('data_source_id')->constrained('data_sources')->cascadeOnDelete();
                $table->string('external_id', 191);
                $table->string('record_type', 50)->default('event');
                $table->string('source_url', 1000)->nullable();
                $table->timestamp('fetched_at')->nullable();
                $table->longText('payload')->nullable()->comment('原始 JSON/CSV 行');
                $table->string('payload_hash', 64)->nullable();
                $table->string('import_status', 30)->default('pending')->comment('pending/parsed/normalized/skipped/failed');
                $table->text('error_message')->nullable();
                $table->string('normalized_entity_type', 30)->nullable();
                $table->unsignedBigInteger('normalized_entity_id')->nullable();
                $table->timestamps();

                $table->unique(['data_source_id', 'external_id']);
                $table->index('import_status');
                $table->index(['normalized_entity_type', 'normalized_entity_id'], 'raw_norm_entity_idx');
            });
        }

        if (!Schema::hasTable('external_entity_maps')) {
            Schema::create('external_entity_maps', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 30);
                $table->unsignedBigInteger('entity_id');
                $table->foreignId('data_source_id')->constrained('data_sources')->cascadeOnDelete();
                $table->string('external_id', 191);
                $table->string('external_url', 1000)->nullable();
                $table->string('match_method', 30)->default('external_id')->comment('external_id/name/manual/fixture');
                $table->decimal('match_confidence', 4, 3)->default(1.000);
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->unique(['data_source_id', 'entity_type', 'external_id'], 'ext_map_source_entity_unique');
                $table->index(['entity_type', 'entity_id']);
            });
        }

        if (!Schema::hasTable('merge_candidates')) {
            Schema::create('merge_candidates', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 30);
                $table->unsignedBigInteger('primary_entity_id');
                $table->unsignedBigInteger('candidate_entity_id');
                $table->decimal('score', 5, 2)->default(0);
                $table->text('reason')->nullable();
                $table->string('status', 20)->default('pending')->comment('pending/merged/rejected');
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->unique(['entity_type', 'primary_entity_id', 'candidate_entity_id'], 'merge_pair_unique');
                $table->index('status');
            });
        }

        if (!Schema::hasTable('coverage_snapshots')) {
            Schema::create('coverage_snapshots', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 20)->comment('year/region/theme/global');
                $table->string('scope_key', 50);
                $table->json('metrics');
                $table->timestamp('computed_at')->nullable();
                $table->timestamps();

                $table->unique(['scope', 'scope_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coverage_snapshots');
        Schema::dropIfExists('merge_candidates');
        Schema::dropIfExists('external_entity_maps');
        Schema::dropIfExists('raw_records');
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('data_sources');
    }
};
