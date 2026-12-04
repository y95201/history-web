<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * knowledge_relations — 统一知识关系表
 *
 * 采用「单一权威方向」存储：每条关系只存一行，展示层通过 INVERSE 字典双向查询，
 * 避免同一关系存两条相反记录导致数据矛盾。
 *
 * source_type / target_type 只允许在 App\Support\KnowledgeTypes::ENTITY_TYPES 中定义的类型，
 * 由模型层校验，禁止任意表名注入。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_relations', function (Blueprint $table) {
            $table->id();

            // 主体
            $table->string('source_type', 30)->comment('person/place/work/event/civilization/political_entity/region');
            $table->unsignedBigInteger('source_id');
            // 客体
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id');

            // 关系类型
            $table->string('relation_type', 40)->comment('见 KnowledgeTypes::RELATION_TYPES');

            // 关系说明
            $table->text('description')->nullable()->comment('关系描述');

            // 关系有效时间（可为空 = 不限于特定时间）
            $table->integer('start_year')->nullable();
            $table->integer('end_year')->nullable();
            $table->string('time_precision', 20)->default('exact');

            // 真实性
            $table->string('confidence_level', 20)->default('probable')
                ->comment('verified/probable/disputed/uncertain');
            $table->foreignId('source_reference_id')->nullable()
                ->constrained('source_references')->nullOnDelete();
            $table->text('source_note')->nullable()->comment('关系来源说明/争议说明');

            // 排序与状态
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['source_type', 'source_id'], 'idx_rel_source');
            $table->index(['target_type', 'target_id'], 'idx_rel_target');
            $table->index('relation_type');
            $table->unique(
                ['source_type', 'source_id', 'relation_type', 'target_type', 'target_id'],
                'uniq_relation'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_relations');
    }
};
