<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->nullable();
            $table->string('media_type', 30)->comment('类型：image/video/audio/document/model_3d');
            $table->string('file_name', 255);
            $table->string('mime_type', 100)->nullable();
            $table->bigInteger('file_size')->nullable()->comment('文件大小（字节）');
            $table->string('disk', 50)->default('local')->comment('存储磁盘');
            $table->string('path', 500)->comment('文件路径');
            $table->string('url', 500)->nullable();

            // 关联（多态）
            $table->nullableMorphs('mediable');

            $table->string('license', 100)->nullable()->comment('授权类型');
            $table->string('source', 200)->nullable()->comment('来源');
            $table->string('source_url', 500)->nullable();
            $table->boolean('is_original')->default(true)->comment('是否原作/原始文件');

            $table->text('description')->nullable();

            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index('media_type');
            // nullableMorphs 已自动创建索引
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
