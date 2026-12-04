<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_works', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('title_en', 200)->nullable();
            $table->string('work_type', 50)->comment('类型：书籍/绘画/雕塑/建筑/音乐/电影等');
            $table->foreignId('civilization_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->foreignId('period_id')->nullable()->constrained('historical_periods')->nullOnDelete();

            $table->integer('created_year')->nullable();
            $table->string('year_precision', 20)->default('exact');

            $table->string('creator_display', 200)->nullable()->comment('创作者显示名（冗余字段）');
            $table->string('origin_location', 200)->nullable();

            $table->text('description')->nullable();
            $table->longText('content')->nullable()->comment('作品内容/歌词/剧情等');

            $table->string('license', 100)->nullable()->comment('授权类型：公有领域/CC BY 等');
            $table->string('source_url', 500)->nullable();

            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index('created_year');
            $table->index('work_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_works');
    }
};
