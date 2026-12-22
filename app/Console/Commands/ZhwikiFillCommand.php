<?php

namespace App\Console\Commands;

use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalWork;
use App\Models\History\PoliticalEntity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 用维基百科正文回填历史库缺失的简介/详情（幂等）。
 *
 * 数据来源为维基百科 dump 抽取的条目正文，经 wikitext 清洗后
 * 按「记录 -> 条目」映射回填。只填空白字段，已有内容不覆盖。
 *
 * 记录定位优先用稳定业务键（external_id / QID、著作标题），
 * 其次才回退到自增 id——这样同一份回填数据既能用于本地库，也能用于
 * id 分配不同的线上库。
 *
 * 用法:
 *   php artisan history:zhwiki-fill --file=database/data/zhwiki/fill.json --dry-run
 *   php artisan history:zhwiki-fill --file=database/data/zhwiki/fill.json
 */
class ZhwikiFillCommand extends Command
{
    protected $signature = 'history:zhwiki-fill
        {--file= : 回填数据 JSON（events/people/entities/works 四组）}
        {--overwrite : 覆盖已有内容（默认只补空白）}
        {--dry-run : 只预览，不写入数据库}';

    protected $description = '用维基百科正文回填缺失的事件/人物/政权/著作简介详情（幂等）';

    private array $stats = [
        'event_filled' => 0,
        'person_filled' => 0,
        'entity_filled' => 0,
        'work_filled' => 0,
        'skipped' => 0,
        'not_found' => 0,
    ];

    private bool $overwrite = false;

    public function handle(): int
    {
        $file = $this->option('file');
        if (!$file) {
            $this->error('必须指定 --file');
            return self::FAILURE;
        }
        if (!is_file($file)) {
            $this->error("文件不存在：{$file}");
            return self::FAILURE;
        }

        $payload = json_decode(file_get_contents($file), true);
        if (!is_array($payload)) {
            $this->error('JSON 解析失败');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->overwrite = (bool) $this->option('overwrite');

        DB::beginTransaction();
        try {
            $this->fillEvents($payload['events'] ?? []);
            $this->fillPeople($payload['people'] ?? []);
            $this->fillEntities($payload['entities'] ?? []);
            $this->fillWorks($payload['works'] ?? []);

            if ($dryRun) {
                DB::rollBack();
                $this->warn('dry-run：以上为预览，已回滚，未写入数据库。');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('回填失败，已回滚：' . $e->getMessage());
            return self::FAILURE;
        }

        $this->line('');
        $this->line('回填统计：');
        foreach ($this->stats as $k => $v) {
            $this->line("  {$k}: {$v}");
        }
        return self::SUCCESS;
    }

    /**
     * 按稳定业务键定位记录：external_id（QID）优先，其次标题，最后自增 id。
     */
    private function locate(string $table, array $row, ?string $titleCol = null)
    {
        if (!empty($row['external_id'])) {
            $rec = DB::table($table)->where('external_id', $row['external_id'])->first();
            if ($rec) {
                return $rec;
            }
        }
        if ($titleCol && !empty($row['title'])) {
            $rec = DB::table($table)->where($titleCol, $row['title'])->first();
            if ($rec) {
                return $rec;
            }
        }
        if (!empty($row['title_en']) && $titleCol) {
            $rec = DB::table($table)->where($titleCol, $row['title_en'])->first();
            if ($rec) {
                return $rec;
            }
        }
        $id = (int) ($row['id'] ?? 0);
        if ($id) {
            return DB::table($table)->where('id', $id)->first();
        }
        return null;
    }

    private function fillEvents(array $rows): void
    {
        foreach ($rows as $row) {
            $event = $this->locate('historical_events', $row);
            if (!$event) {
                $this->stats['not_found']++;
                continue;
            }
            $fill = [];
            if (!empty($row['summary']) && ($this->overwrite || empty($event->summary))) {
                $fill['summary'] = $row['summary'];
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($event->detail))) {
                $fill['detail'] = $row['detail'];
            }
            if ($fill) {
                DB::table('historical_events')->where('id', $event->id)->update($fill);
                $this->stats['event_filled']++;
            }
        }
    }

    private function fillPeople(array $rows): void
    {
        foreach ($rows as $row) {
            $person = $this->locate('historical_people', $row);
            if (!$person) {
                $this->stats['not_found']++;
                continue;
            }
            $fill = [];
            if (!empty($row['summary']) && ($this->overwrite || empty($person->summary))) {
                $fill['summary'] = $row['summary'];
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($person->biography))) {
                $fill['biography'] = $row['detail'];
            }
            if ($fill) {
                DB::table('historical_people')->where('id', $person->id)->update($fill);
                $this->stats['person_filled']++;
            }
        }
    }

    private function fillEntities(array $rows): void
    {
        foreach ($rows as $row) {
            $entity = $this->locate('political_entities', $row);
            if (!$entity) {
                $this->stats['not_found']++;
                continue;
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($entity->description))) {
                DB::table('political_entities')->where('id', $entity->id)
                    ->update(['description' => $row['detail']]);
                $this->stats['entity_filled']++;
            }
        }
    }

    private function fillWorks(array $rows): void
    {
        foreach ($rows as $row) {
            $work = $this->locate('historical_works', $row, 'title');
            if (!$work) {
                $this->stats['not_found']++;
                continue;
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($work->description))) {
                DB::table('historical_works')->where('id', $work->id)
                    ->update(['description' => $row['detail']]);
                $this->stats['work_filled']++;
            }
        }
    }
}
