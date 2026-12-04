<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_places', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('name_en', 200)->nullable();
            $table->string('place_type', 50)->nullable()->comment('类型：城市/建筑/遗址/山脉/河流等');
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->foreignId('political_entity_id')->nullable()->constrained('political_entities')->nullOnDelete();

            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            $table->integer('elevation')->nullable()->comment('海拔（米）');

            $table->integer('founded_year')->nullable();
            $table->integer('destroyed_year')->nullable();

            $table->text('description')->nullable();
            $table->text('historical_significance')->nullable();

            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_places');
    }
};
