<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('civilizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('文明名称');
            $table->string('name_en', 100)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('civilizations')->nullOnDelete();
            $table->integer('start_year')->nullable()->comment('出现年份');
            $table->integer('end_year')->nullable()->comment('结束年份');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('civilizations');
    }
};
