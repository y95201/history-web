<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('test_items')) {
            return;
        }

        Schema::create('test_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->comment('条目标题');
            $table->string('category', 60)->comment('分类：war / politics / science / culture 等');
            $table->integer('year')->comment('年份（负数=公元前）');
            $table->text('description')->nullable()->comment('简要描述');
            $table->string('source', 200)->nullable()->comment('来源/出处');
            $table->decimal('importance', 3, 2)->default(0.5)->comment('重要性 0-1');
            $table->boolean('status')->default(true)->comment('是否启用');
            $table->timestamps();
            $table->softDeletes();

            $table->index('year');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_items');
    }
};
