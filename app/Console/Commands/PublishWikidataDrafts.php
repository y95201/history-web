<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 把指定范围内的 Wikidata 草稿批量发布（status 0 → 1）。
 * 仅发布已具备基础字段的记录，默认要求事件有坐标。
 */
class PublishWikidataDrafts extends Command
{
    protected $signature = 'history:wikidata:publish
        {--dataset=events : events/people/polities}
        {--from= : 起始年份}
        {--to= : 结束年份}
        {--require-coords : 只发布有坐标的记录（事件默认需要）}
        {--dry-run : 只统计，不写库}';

    protected $description = '批量发布指定年份范围内的 Wikidata 草稿（保持 confidence=probable，不标记为已核实）';

    public function handle(): int
    {
        $dataset = (string) $this->option('dataset');
        $from = (int) ($this->option('from') ?: 1800);
        $to = (int) ($this->option('to') ?: 2026);
        $requireCoords = (bool) $this->option('require-coords') || $dataset === 'events';
        $dryRun = (bool) $this->option('dry-run');

        [$table, $yearColumn] = match ($dataset) {
            'events' => ['historical_events', 'start_year'],
            'people' => ['historical_people', 'birth_year'],
            'polities' => ['political_entities', 'start_year'],
            'works' => ['historical_works', 'created_year'],
            default => [null, null],
        };

        if (!$table) {
            $this->error('暂不支持该数据集：' . $dataset);

            return self::FAILURE;
        }

        $query = DB::table($table)
            ->whereNull('deleted_at')
            ->where('status', 0)
            ->whereBetween($yearColumn, [$from, $to]);

        if ($dataset === 'works') {
            // 作品表没有 external_id 列，用跨源映射表识别 Wikidata 来源
            $query->whereIn('id', DB::table('external_entity_maps')->where('entity_type', 'work')->select('entity_id'));
        } else {
            $query->where('external_id', 'like', 'wikidata:%');
        }

        if ($requireCoords && $table === 'historical_events') {
            $query->whereNotNull('latitude')->whereNotNull('longitude');
        }

        $count = (clone $query)->count();
        $this->line("候选草稿：{$count} 条（{$dataset}，{$from}—{$to}）");

        if ($dryRun || $count === 0) {
            return self::SUCCESS;
        }

        $fields = ['status' => 1, 'updated_at' => now()];
        if ($dataset !== 'works') {
            // historical_works 没有 confidence_level 列
            $fields['confidence_level'] = 'probable';
        }
        $updated = $query->update($fields);

        $this->info("已发布 {$updated} 条；未标记为已核实。");

        return self::SUCCESS;
    }
}
