<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_references', function (Blueprint $table) {
            $table->id();
            $table->string('title', 300)->comment('文献标题');
            $table->string('author', 200)->nullable();
            $table->string('publisher', 200)->nullable();
            $table->integer('publish_year')->nullable();
            $table->string('source_type', 50)->nullable()->comment('类型：书籍/论文/网站/纪录片等');
            $table->string('url', 500)->nullable();
            $table->text('access_notes')->nullable()->comment('访问备注/存档信息');

            // 关联（多态）
            $table->nullableMorphs('referenceable');

            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_references');
    }
};
