<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 事件-人物 多对多
        Schema::create('event_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('historical_events')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('historical_people')->cascadeOnDelete();
            $table->string('role', 50)->nullable()->comment('在事件中的角色：参与者/领导者/受害者等');
            $table->unsignedTinyInteger('importance')->default(3);
            $table->timestamps();

            $table->unique(['event_id', 'person_id']);
        });

        // 事件-地区 多对多
        Schema::create('event_regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('historical_events')->cascadeOnDelete();
            $table->foreignId('region_id')->constrained('regions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'region_id']);
        });

        // 人物-作品 多对多（创作者）
        Schema::create('person_works', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('historical_people')->cascadeOnDelete();
            $table->foreignId('work_id')->constrained('historical_works')->cascadeOnDelete();
            $table->string('role', 50)->default('creator')->comment('角色：creator/editor/translator等');
            $table->timestamps();

            $table->unique(['person_id', 'work_id', 'role']);
        });

        // 场景-事件 多对多
        Schema::create('scene_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scene_id')->constrained('historical_scenes')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('historical_events')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['scene_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scene_events');
        Schema::dropIfExists('person_works');
        Schema::dropIfExists('event_regions');
        Schema::dropIfExists('event_people');
    }
};
