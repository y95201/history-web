<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * historical_regions — 历史区域表（带时间版本 + GeoJSON 边界）
 *
 * 一个政权/文明在不同历史时期可以有多条记录（疆域变化时新建一条而非覆盖）。
 * geometry 字段存 GeoJSON Polygon/MultiPolygon 文本，由前端解析渲染。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_regions', function (Blueprint $table) {
            $table->id();

            // 名称 + 类型
            $table->string('name', 150)->comment('历史区域名称');
            $table->string('region_type', 50)->comment('political_territory/cultural_influence/activity_area/disputed_area');

            // 关联
            $table->foreignId('civilization_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->foreignId('political_entity_id')->nullable()->constrained('political_entities')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();

            // 时间（版本化）
            $table->integer('start_year')->comment('该版本生效年份（负数=公元前）');
            $table->integer('end_year')->comment('该版本失效年份');
            $table->string('start_precision', 20)->default('exact');
            $table->string('end_precision', 20)->default('exact');

            // GeoJSON 边界（Polygon 或 MultiPolygon）
            $table->longText('geometry')->nullable()->comment('GeoJSON geometry JSON 文本');
            $table->string('geometry_type', 30)->nullable()->comment('Polygon/MultiPolygon');

            // 可信度 + 来源
            $table->string('control_status', 30)->default('controlled')->comment('controlled/claimed/influenced/disputed/approximate');
            $table->string('confidence_level', 30)->default('approximate')->comment('exact/high/medium/low/approximate');
            $table->text('source_reference')->nullable()->comment('资料来源说明');
            $table->text('notes')->nullable()->comment('争议说明、不确定性标注');

            // 视觉
            $table->string('display_color', 20)->nullable()->comment('前端显示颜色（hex）');
            $table->float('display_opacity', 3, 2)->default(0.35)->comment('前端显示透明度（0-1）');

            // 状态
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['start_year', 'end_year']);
            $table->index(['region_type']);
            $table->index(['civilization_id']);
            $table->index(['political_entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_regions');
    }
};
