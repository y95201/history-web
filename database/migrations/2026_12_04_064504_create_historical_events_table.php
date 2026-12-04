<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->comment('事件标题');
            $table->string('title_en', 200)->nullable();
            $table->foreignId('period_id')->nullable()->constrained('historical_periods')->nullOnDelete();
            $table->foreignId('political_entity_id')->nullable()->constrained('political_entities')->nullOnDelete();

            // 时间字段
            $table->integer('start_year')->comment('开始年份（负数=公元前）');
            $table->integer('start_month')->nullable()->comment('开始月份 1-12');
            $table->integer('start_day')->nullable()->comment('开始日 1-31');
            $table->integer('end_year')->nullable();
            $table->integer('end_month')->nullable();
            $table->integer('end_day')->nullable();
            $table->string('year_precision', 20)->default('year')->comment('时间精度：exact/decade/century/approximate/unknown');
            $table->text('date_controversy')->nullable()->comment('时间争议说明');

            // 地点
            $table->string('location_name', 200)->nullable()->comment('发生地点名称');
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            $table->foreignId('place_id')->nullable()->comment('关联历史地点（无外键约束以避免循环依赖）');

            // 内容
            $table->text('summary')->nullable()->comment('事件简介');
            $table->longText('detail')->nullable()->comment('详细内容');
            $table->longText('background')->nullable()->comment('历史背景');
            $table->longText('consequence')->nullable()->comment('历史影响');

            $table->unsignedTinyInteger('importance')->default(3)->comment('重要性 1-5');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index('start_year');
            $table->index(['period_id', 'start_year']);
            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_events');
    }
};
