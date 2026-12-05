<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 近现代历史数据建设所需的兼容性扩展。
 *
 * 设计原则：
 *  - 只新增可空字段/新表，不修改、不删除已有字段。
 *  - 所有变更使用 hasColumn / hasTable 判断，可重复执行。
 *  - external_id 作为跨批次数导入的稳定去重键，避免用标题做唯一键。
 *  - entity_sources 作为「实体 → 来源」的规范中间表，避免重复写入来源行。
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- 历史时期 ----------
        Schema::table('historical_periods', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_periods', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
        });

        // ---------- 地区 ----------
        Schema::table('regions', function (Blueprint $table) {
            if (!Schema::hasColumn('regions', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
        });

        // ---------- 政权 ----------
        Schema::table('political_entities', function (Blueprint $table) {
            if (!Schema::hasColumn('political_entities', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
            if (!Schema::hasColumn('political_entities', 'capital')) {
                $table->string('capital', 150)->nullable()->comment('首都/政治中心');
            }
            if (!Schema::hasColumn('political_entities', 'predecessor_id')) {
                $table->unsignedBigInteger('predecessor_id')->nullable()->comment('前身政权 ID');
            }
            if (!Schema::hasColumn('political_entities', 'successor_id')) {
                $table->unsignedBigInteger('successor_id')->nullable()->comment('后继政权 ID');
            }
            if (!Schema::hasColumn('political_entities', 'confidence_level')) {
                $table->string('confidence_level', 20)->default('verified')->comment('verified/probable/disputed/uncertain');
            }
        });

        // ---------- 历史事件 ----------
        Schema::table('historical_events', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_events', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
            if (!Schema::hasColumn('historical_events', 'event_type')) {
                $table->string('event_type', 40)->nullable()->after('title_en')
                    ->comment('politics/war/colonial_independence/international/economy/science/society_culture/disaster_health');
            }
            if (!Schema::hasColumn('historical_events', 'confidence_level')) {
                $table->string('confidence_level', 20)->default('verified')->comment('verified/probable/disputed/uncertain');
            }
            if (!Schema::hasColumn('historical_events', 'controversy_note')) {
                $table->text('controversy_note')->nullable()->comment('历史争议说明');
            }
            if (!Schema::hasColumn('historical_events', 'is_representative_location')) {
                $table->boolean('is_representative_location')->default(false)->comment('坐标是否为代表性位置');
            }
        });

        // ---------- 历史人物 ----------
        Schema::table('historical_people', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_people', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
            if (!Schema::hasColumn('historical_people', 'confidence_level')) {
                $table->string('confidence_level', 20)->default('verified');
            }
        });

        // ---------- 历史地点 ----------
        Schema::table('historical_places', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_places', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->unique('external_id');
            }
            if (!Schema::hasColumn('historical_places', 'confidence_level')) {
                $table->string('confidence_level', 20)->default('verified');
            }
        });

        // ---------- 来源 ----------
        Schema::table('source_references', function (Blueprint $table) {
            if (!Schema::hasColumn('source_references', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('id')->comment('稳定导入键');
                $table->index('external_id');
            }
        });

        // ---------- 实体 ↔ 来源 中间表 ----------
        if (!Schema::hasTable('entity_sources')) {
            Schema::create('entity_sources', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 30);
                $table->unsignedBigInteger('entity_id');
                $table->foreignId('source_reference_id')->constrained('source_references')->cascadeOnDelete();
                $table->string('note', 255)->nullable()->comment('该来源支持的具体内容');
                $table->boolean('verified')->default(true);
                $table->timestamps();

                $table->unique(['entity_type', 'entity_id', 'source_reference_id'], 'uniq_entity_source');
                $table->index(['entity_type', 'entity_id'], 'idx_entity_source_entity');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_sources');

        foreach ([
            'historical_people' => ['confidence_level', 'external_id'],
            'historical_places' => ['confidence_level', 'external_id'],
            'historical_events' => ['is_representative_location', 'controversy_note', 'confidence_level', 'event_type', 'external_id'],
            'political_entities' => ['confidence_level', 'successor_id', 'predecessor_id', 'capital', 'external_id'],
            'regions' => ['external_id'],
            'historical_periods' => ['external_id'],
        ] as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($blueprint->getTable(), $column)) {
                        $blueprint->dropColumn($column);
                    }
                }
            });
        }

        Schema::table('source_references', function (Blueprint $table) {
            if (Schema::hasColumn('source_references', 'external_id')) {
                $table->dropColumn('external_id');
            }
        });
    }
};
