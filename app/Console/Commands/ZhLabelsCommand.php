<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 用中文标签回填英文主标题（幂等）。
 *
 * 背景：atlas 数据集采集时把 Wikidata 的英文标签写进了 title/name，
 * 导致前端大量展示英文。raw_records 里保留了采集时的中文 itemLabel，
 * 本命令据此把主标题换成中文，原英文存入 title_en / name_en。
 *
 * 用法：
 *   php artisan history:zh-labels --dry-run    # 预览命中情况
 *   php artisan history:zh-labels              # 正式回填
 */
class ZhLabelsCommand extends Command
{
    protected $signature = 'history:zh-labels
        {--labels= : raw_records 中文标签映射文件（按类型分组）}
        {--wikidata= : Wikidata 镜像抓取的中文标签文件（QID => 标签）}
        {--machine= : 机器翻译结果文件（分组 => 标识 => 译文）}
        {--curated= : 人工精修译名文件（优先级最高）}
        {--curated-dir= : 人工精修译名分片目录（读取其中所有 json）}
        {--works-map= : 著作英文标题 => 中文标题 映射文件}
        {--dry-run : 只报告，不写库}
        {--only= : 只处理指定表，如 events}';

    protected $description = '用中文标签回填英文主标题（事件/人物/政权/著作/地点）';

    /** 主字段 / 英文副字段 / 主表 / 匹配方式 */
    private array $targets = [
        'events' => ['historical_events', 'title', 'title_en', 'qid'],
        'people' => ['historical_people', 'name', 'name_en', 'qid'],
        'entities' => ['political_entities', 'name', 'name_en', 'qid'],
        'places' => ['historical_places', 'name', 'name_en', 'qid'],
        'works' => ['historical_works', 'title', 'title_en', 'title'],
    ];

    public function handle(): int
    {
        $root = base_path();
        $labelsFile = $this->option('labels') ?: $root . '/database/data/labels/zh_labels.json';
        $wikidataFile = $this->option('wikidata') ?: $root . '/database/data/labels/wikidata_zh_labels.json';
        $machineFile = $this->option('machine') ?: $root . '/database/data/labels/machine_zh_map.json';
        $curatedFile = $this->option('curated') ?: $root . '/database/data/labels/curated_zh_map.json';
        $worksMapFile = $this->option('works-map') ?: $root . '/database/data/labels/works_zh_map.json';

        $dryRun = (bool) $this->option('dry-run');
        $only = $this->option('only');

        // 汇总标签来源：表类型 => 标识 => 中文名
        $map = [];

        // 1) 按类型分组的标签文件（raw_records 提取）
        if (is_file($labelsFile)) {
            $data = json_decode(file_get_contents($labelsFile), true);
            if (is_array($data)) {
                foreach ($data as $group => $items) {
                    if (!isset($this->targets[$group]) || !is_array($items)) {
                        continue;
                    }
                    foreach ($items as $key => $item) {
                        $zh = is_array($item) ? ($item['zh'] ?? null) : $item;
                        if (is_string($zh) && $zh !== '') {
                            $map[$group][(string) $key] = $zh;
                        }
                    }
                }
            }
        } else {
            $this->warn("标签文件不存在，跳过：{$labelsFile}");
        }

        // 2) Wikidata 镜像抓取的扁平标签（QID => 中文），适用于所有按 QID 匹配的表
        if (is_file($wikidataFile)) {
            $data = json_decode(file_get_contents($wikidataFile), true);
            if (is_array($data)) {
                foreach ($data as $qid => $item) {
                    $zh = is_array($item) ? ($item['zh'] ?? null) : $item;
                    if (!is_string($zh) || $zh === '') {
                        continue;
                    }
                    foreach (['events', 'people', 'entities', 'places'] as $group) {
                        $map[$group][(string) $qid] = $zh;
                    }
                }
            }
        } else {
            $this->warn("标签文件不存在，跳过：{$wikidataFile}");
        }

        // 3) 机器翻译结果（分组 => 标识 => 译文）
        $this->loadGroupedFile($machineFile, $map, ['events', 'people', 'entities', 'works']);

        // 4) 人工精修（优先级最高，覆盖前面的结果）；支持目录下的多个分片
        $this->loadGroupedFile($curatedFile, $map, ['events', 'people', 'entities', 'works']);
        $curatedDir = $this->option('curated-dir') ?: $root . '/database/data/labels/curated';
        if (is_dir($curatedDir)) {
            foreach (glob($curatedDir . '/*.json') ?: [] as $shard) {
                $this->loadGroupedFile($shard, $map, ['events', 'people', 'entities', 'works']);
            }
        }

        // 5) 著作等无 QID 实体的标题映射（按分组：works => {id 或 英文标题 => 中文}）
        $this->loadGroupedFile($worksMapFile, $map, ['works']);

        $this->line('标签来源统计：');
        foreach ($map as $group => $items) {
            $this->line("  {$group}: " . count($items));
        }

        $stats = ['updated' => 0, 'english_kept' => 0, 'missing' => 0];
        $missing = [];

        DB::beginTransaction();
        try {
            foreach ($this->targets as $group => [$table, $mainField, $enField, $matchBy]) {
                if ($only && $only !== $group) {
                    continue;
                }
                if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                    continue;
                }

                $hasExt = \Illuminate\Support\Facades\Schema::hasColumn($table, 'external_id');
                $columns = array_values(array_filter(['id', $mainField, $enField, $hasExt ? 'external_id' : null]));

                $rows = DB::table($table)
                    ->select($columns)
                    ->whereNotNull($mainField)
                    ->where($mainField, '!=', '')
                    ->whereRaw("$mainField NOT REGEXP '[一-龥]'")
                    ->get();

                $updated = 0;
                $miss = 0;

                foreach ($rows as $row) {
                    $zh = $this->lookup($group, $row, $matchBy, $map, $mainField, $hasExt);
                    if ($zh === null) {
                        $miss++;
                        if (count($missing) < 400) {
                            $missing[] = "[{$group}] #{$row->id} " . mb_substr((string) $row->{$mainField}, 0, 70);
                        }
                        continue;
                    }

                    $update = [$mainField => $zh];
                    if (empty($row->{$enField}) && $row->{$mainField} !== $zh) {
                        $update[$enField] = $row->{$mainField};
                    }
                    DB::table($table)->where('id', $row->id)->update($update);
                    $updated++;
                }

                $stats['updated'] += $updated;
                $stats['missing'] += $miss;
                $this->line("  {$table}: 待处理 {$rows->count()}，已回填 {$updated}，未命中 {$miss}");
            }

            if ($dryRun) {
                DB::rollBack();
                $this->warn('dry-run：已回滚，未写入数据库。');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('回填失败，已回滚：' . $e->getMessage());
            return self::FAILURE;
        }

        $this->line('');
        $this->line('统计：已回填 ' . $stats['updated'] . ' 条，未命中 ' . $stats['missing'] . ' 条');

        if ($missing) {
            $this->line('');
            $this->line('未命中样例（前 40 条，需人工或机器翻译兜底）：');
            foreach (array_slice($missing, 0, 40) as $m) {
                $this->line('  ' . $m);
            }
        }

        return self::SUCCESS;
    }

    private function loadGroupedFile(string $file, array &$map, array $groups): void
    {
        if (!is_file($file)) {
            $this->warn("标签文件不存在，跳过：{$file}");
            return;
        }
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            return;
        }
        foreach ($data as $group => $items) {
            if (!in_array($group, $groups, true) || !is_array($items)) {
                continue;
            }
            foreach ($items as $key => $item) {
                $zh = is_array($item) ? ($item['zh'] ?? null) : $item;
                if (is_string($zh) && $zh !== '') {
                    $map[$group][(string) $key] = $zh;
                }
            }
        }
    }

    private function lookup(string $group, $row, string $matchBy, array $map, string $mainField, bool $hasExt): ?string
    {
        $items = $map[$group] ?? [];

        if ($matchBy === 'qid') {
            if (!$hasExt) {
                return null;
            }
            $ext = (string) ($row->external_id ?? '');
            if ($ext === '') {
                return null;
            }
            $qid = str_contains($ext, ':') ? substr($ext, strpos($ext, ':') + 1) : $ext;
            return $items[$qid] ?? $items[$ext] ?? null;
        }

        // 著作等无 QID 的实体，按 id 或英文标题匹配
        $title = trim((string) ($row->{$mainField} ?? ''));
        return $items[(string) ($row->id ?? '')] ?? $items[$title] ?? null;
    }
}
