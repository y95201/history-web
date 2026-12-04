<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 扩展人物 / 地点 / 作品表，补齐本阶段要求的知识实体字段。
 * 使用 hasColumn 判断，保证可重复执行。
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- 人物 ----------
        Schema::table('historical_people', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_people', 'original_name')) {
                $table->string('original_name', 200)->nullable()->after('name')->comment('原始文字名称（如拉丁文、梵文）');
            }
            if (!Schema::hasColumn('historical_people', 'alternative_names')) {
                $table->json('alternative_names')->nullable()->after('other_names')->comment('多语言译名/别称');
            }
            if (!Schema::hasColumn('historical_people', 'birth_place_id')) {
                $table->foreignId('birth_place_id')->nullable()->after('death_year')->constrained('historical_places')->nullOnDelete();
            }
            if (!Schema::hasColumn('historical_people', 'death_place_id')) {
                $table->foreignId('death_place_id')->nullable()->after('birth_place_id')->constrained('historical_places')->nullOnDelete();
            }
            if (!Schema::hasColumn('historical_people', 'portrait_asset_id')) {
                $table->foreignId('portrait_asset_id')->nullable()->after('biography')->constrained('media_assets')->nullOnDelete();
            }
        });

        // ---------- 地点 ----------
        Schema::table('historical_places', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_places', 'original_name')) {
                $table->string('original_name', 200)->nullable()->after('name');
            }
            if (!Schema::hasColumn('historical_places', 'alternative_names')) {
                $table->json('alternative_names')->nullable()->after('name_en');
            }
            if (!Schema::hasColumn('historical_places', 'modern_location')) {
                $table->string('modern_location', 255)->nullable()->after('longitude')->comment('现代地理对应位置');
            }
            if (!Schema::hasColumn('historical_places', 'historical_region')) {
                $table->string('historical_region', 150)->nullable()->after('modern_location')->comment('历史区域/古地名说明');
            }
            if (!Schema::hasColumn('historical_places', 'civilization_id')) {
                $table->foreignId('civilization_id')->nullable()->after('historical_region')->constrained('civilizations')->nullOnDelete();
            }
            if (!Schema::hasColumn('historical_places', 'start_year')) {
                $table->integer('start_year')->nullable()->after('founded_year')->comment('作为该历史地名的起始年');
            }
            if (!Schema::hasColumn('historical_places', 'end_year')) {
                $table->integer('end_year')->nullable()->after('start_year');
            }
            if (!Schema::hasColumn('historical_places', 'time_precision')) {
                $table->string('time_precision', 20)->default('approximate')->after('end_year');
            }
            if (!Schema::hasColumn('historical_places', 'source_reference_id')) {
                $table->foreignId('source_reference_id')->nullable()->after('time_precision')->constrained('source_references')->nullOnDelete();
            }
        });

        // ---------- 作品 ----------
        Schema::table('historical_works', function (Blueprint $table) {
            if (!Schema::hasColumn('historical_works', 'original_title')) {
                $table->string('original_title', 200)->nullable()->after('title');
            }
            if (!Schema::hasColumn('historical_works', 'alternative_titles')) {
                $table->json('alternative_titles')->nullable()->after('title_en');
            }
            if (!Schema::hasColumn('historical_works', 'creation_start_year')) {
                $table->integer('creation_start_year')->nullable()->after('created_year');
            }
            if (!Schema::hasColumn('historical_works', 'creation_end_year')) {
                $table->integer('creation_end_year')->nullable()->after('creation_start_year');
            }
            if (!Schema::hasColumn('historical_works', 'time_precision')) {
                $table->string('time_precision', 20)->default('approximate')->after('year_precision');
            }
            if (!Schema::hasColumn('historical_works', 'media_asset_id')) {
                $table->foreignId('media_asset_id')->nullable()->after('content')->constrained('media_assets')->nullOnDelete();
            }
            if (!Schema::hasColumn('historical_works', 'source_reference_id')) {
                $table->foreignId('source_reference_id')->nullable()->after('media_asset_id')->constrained('source_references')->nullOnDelete();
            }
            if (!Schema::hasColumn('historical_works', 'copyright_status')) {
                $table->string('copyright_status', 50)->nullable()->after('license')->comment('public_domain/copyrighted/unknown');
            }
        });
    }

    public function down(): void
    {
        Schema::table('historical_people', function (Blueprint $table) {
            foreach (['portrait_asset_id', 'death_place_id', 'birth_place_id', 'alternative_names', 'original_name'] as $col) {
                if (Schema::hasColumn('historical_people', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('historical_places', function (Blueprint $table) {
            foreach (['source_reference_id', 'time_precision', 'end_year', 'start_year', 'civilization_id', 'historical_region', 'modern_location', 'alternative_names', 'original_name'] as $col) {
                if (Schema::hasColumn('historical_places', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('historical_works', function (Blueprint $table) {
            foreach (['copyright_status', 'source_reference_id', 'media_asset_id', 'time_precision', 'creation_end_year', 'creation_start_year', 'alternative_titles', 'original_title'] as $col) {
                if (Schema::hasColumn('historical_works', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
