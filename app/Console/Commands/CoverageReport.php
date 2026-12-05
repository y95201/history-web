<?php

namespace App\Console\Commands;

use App\Services\Data\CoverageService;
use Illuminate\Console\Command;

class CoverageReport extends Command
{
    protected $signature = 'history:coverage:report
        {--year= : 只看某一年}
        {--snapshot : 同时保存覆盖率快照}
        {--json : 输出 JSON}';

    protected $description = '输出真实数据覆盖率报告（年份、地区、主题、字段完整率）';

    public function handle(CoverageService $coverage): int
    {
        if ($year = $this->option('year')) {
            $data = $coverage->yearMetrics((int) $year);
        } else {
            $data = $this->option('snapshot') ? $coverage->snapshot() : $coverage->globalReport();
        }

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        if (isset($data['totals'])) {
            $this->info('== 总量 ==');
            $this->table(array_keys($data['totals']), [array_values($data['totals'])]);

            $yc = $data['year_coverage'];
            $this->info("== 年份覆盖 ==\n{$yc['years_with_events']}/{$yc['years_in_range']} 年有事件（" . round($yc['ratio'] * 100, 1) . '%）');
            if ($yc['zero_years']) {
                $this->warn('无事件年份：' . implode(', ', $yc['zero_years']));
            }

            $this->info('== 主题 ==');
            $this->table(['类型', '事件数'], array_map(fn ($t) => [$t['type'], $t['events']], $data['themes']));

            $this->info('== 大洲 ==');
            $this->table(['大洲', '事件数'], array_map(fn ($c) => [$c['name'], $c['events']], $data['continents']));

            $this->info('== 完整率 ==');
            $this->table(['指标', '数量/比例'], array_map(
                fn ($k, $v) => [$k, $v],
                array_keys($data['completeness']),
                array_values($data['completeness'])
            ));
        } else {
            $this->info('== ' . $data['year'] . ' 年 ==');
            $this->table(['指标', '值'], [
                ['事件', $data['events']],
                ['有坐标事件', $data['events_with_coords']],
                ['把该年作为活动期的在世人物', $data['people_alive']],
                ['该年存在的政权', $data['entities_active']],
                ['该年作品', $data['works']],
                ['关联来源', $data['sources']],
            ]);
            $this->table(['主题', '事件数'], array_map(fn ($k, $v) => [$k, $v], array_keys($data['event_types']), array_values($data['event_types'])));
            $this->table(['地区', '事件数'], array_map(fn ($r) => [$r['name'], $r['events']], $data['regions']));
        }

        return self::SUCCESS;
    }
}
