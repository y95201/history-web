<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('political_entities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->comment('政权名称');
            $table->string('name_en', 150)->nullable();
            $table->string('type', 50)->nullable()->comment('类型：帝国/王国/共和国/城邦/部落等');
            $table->foreignId('civilization_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->integer('start_year')->nullable();
            $table->integer('end_year')->nullable();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('political_entities');
    }
};
