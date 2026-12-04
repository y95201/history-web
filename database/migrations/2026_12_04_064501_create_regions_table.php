<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('地区名称');
            $table->string('name_en', 100)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('regions')->nullOnDelete()->comment('父级地区');
            $table->text('description')->nullable();
            $table->decimal('latitude', 10, 6)->nullable()->comment('中心点纬度');
            $table->decimal('longitude', 10, 6)->nullable()->comment('中心点经度');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};
