<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_scenes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('name_en', 200)->nullable();
            $table->string('scene_type', 50)->nullable()->comment('类型：城市/建筑/战场/生活场景等');
            $table->foreignId('period_id')->nullable()->constrained('historical_periods')->nullOnDelete();
            $table->foreignId('place_id')->nullable()->constrained('historical_places')->nullOnDelete();

            $table->integer('year')->nullable()->comment('场景代表年份');
            $table->string('description', 500)->nullable();
            $table->longText('script')->nullable()->comment('场景脚本/叙事内容');

            // 3D 资源
            $table->string('model_file', 500)->nullable()->comment('GLB/GLTF 模型文件路径');
            $table->string('texture_url', 500)->nullable();
            $table->json('camera_settings')->nullable()->comment('镜头设置 JSON');
            $table->json('lighting_settings')->nullable()->comment('光照设置 JSON');

            // 资源状态
            $table->unsignedTinyInteger('quality')->default(3)->comment('质量 1-5');
            $table->boolean('is_code_generated')->default(true)->comment('是否代码生成场景');
            $table->string('code_path', 255)->nullable()->comment('代码生成场景的组件路径');

            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_scenes');
    }
};
