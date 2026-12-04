<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('时期名称：如古典时代、中世纪、文艺复兴');
            $table->string('name_en', 100)->nullable()->comment('英文名称');
            $table->integer('start_year')->comment('开始年份（负数=公元前）');
            $table->integer('end_year')->comment('结束年份');
            $table->text('description')->nullable()->comment('时期简介');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1)->comment('0=下线 1=发布');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['start_year', 'end_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_periods');
    }
};
