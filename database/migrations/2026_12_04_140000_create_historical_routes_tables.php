<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 历史路线 + 路线节点
 *
 * 路线节点按 sequence 排序；节点可关联 HistoricalPlace，也可仅有大致经纬度。
 * 证据等级与可信度分级，禁止把示意路线当作真实史料路线。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_routes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('original_name', 200)->nullable();
            $table->json('alternative_names')->nullable();
            $table->string('route_type', 30)->comment('travel/migration/military/trade/maritime/cultural/diplomatic/exploration/other');
            $table->text('description')->nullable();
            $table->text('historical_background')->nullable();

            $table->integer('start_year')->nullable();
            $table->integer('end_year')->nullable();
            $table->string('time_precision', 20)->default('approximate');

            $table->foreignId('start_place_id')->nullable()->constrained('historical_places')->nullOnDelete();
            $table->foreignId('end_place_id')->nullable()->constrained('historical_places')->nullOnDelete();
            $table->foreignId('civilization_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->foreignId('political_entity_id')->nullable()->constrained('political_entities')->nullOnDelete();

            // 可选：完整路径（GeoJSON LineString），有则优先使用
            $table->longText('route_geometry')->nullable()->comment('GeoJSON LineString');

            $table->string('evidence_level', 30)->default('documented')
                ->comment('documented/reconstructed/approximate/illustrative');
            $table->string('confidence_level', 20)->default('medium')->comment('high/medium/low/unknown');
            $table->foreignId('source_reference_id')->nullable()->constrained('source_references')->nullOnDelete();
            $table->text('uncertainty_note')->nullable()->comment('不确定性/争议说明');

            // 视觉
            $table->string('display_color', 20)->nullable();
            $table->float('display_width', 4, 2)->default(1.6);
            $table->string('line_style', 20)->default('solid')->comment('solid/dashed');

            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['start_year', 'end_year']);
            $table->index('route_type');
            $table->index('status');
        });

        Schema::create('historical_route_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained('historical_routes')->cascadeOnDelete();
            $table->foreignId('place_id')->nullable()->constrained('historical_places')->nullOnDelete();

            $table->unsignedSmallInteger('sequence')->default(0)->comment('顺序，从 1 开始');
            $table->integer('arrival_year')->nullable();
            $table->integer('departure_year')->nullable();
            $table->string('time_precision', 20)->default('approximate');

            // 无 place 时使用这些坐标；有 place 时可为空（取 place 坐标）
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();

            $table->string('label', 150)->nullable()->comment('节点显示名称');
            $table->text('description')->nullable();
            $table->string('evidence_level', 30)->default('documented');
            $table->foreignId('source_reference_id')->nullable()->constrained('source_references')->nullOnDelete();

            // 与上一节点之间的路段是否未知（未知则用虚线/不连接）
            $table->boolean('segment_unknown')->default(false)->comment('上一段路径未知');
            $table->boolean('is_pivot')->default(false)->comment('是否关键节点（强调显示）');

            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();

            $table->index(['route_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_route_stops');
        Schema::dropIfExists('historical_routes');
    }
};
