<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_people', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('姓名');
            $table->string('other_names', 255)->nullable()->comment('别名/字号/谥号，逗号分隔');
            $table->string('name_en', 100)->nullable();
            $table->string('gender', 10)->nullable();
            $table->foreignId('civilization_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->foreignId('political_entity_id')->nullable()->constrained('political_entities')->nullOnDelete();

            $table->integer('birth_year')->nullable();
            $table->integer('death_year')->nullable();
            $table->string('birth_year_precision', 20)->default('exact');
            $table->string('death_year_precision', 20)->default('exact');
            $table->string('birth_place', 200)->nullable();
            $table->decimal('birth_latitude', 10, 6)->nullable();
            $table->decimal('birth_longitude', 10, 6)->nullable();

            $table->json('activity_locations')->nullable()->comment('主要活动地点 JSON');
            $table->string('occupation', 100)->nullable()->comment('身份/职业');
            $table->string('category', 50)->nullable()->comment('分类：政治家/军事家/思想家/艺术家等');

            $table->text('summary')->nullable();
            $table->longText('biography')->nullable()->comment('详细生平');

            $table->unsignedTinyInteger('importance')->default(3);
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index('birth_year');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_people');
    }
};
