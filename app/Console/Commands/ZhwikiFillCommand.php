<?php

namespace App\Console\Commands;

use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalWork;
use App\Models\History\PoliticalEntity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 用中文维基百科正文回填历史库缺失的简介/详情（幂等）。
 *
 * 数据来源为 zhwiki multistream dump 抽取的条目正文，经 wikitext 清洗后
 * 按「记录ID -> 条目标题」映射回填。只填空白字段，已有内容不覆盖。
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

    protected $description = '用中文维基百科正文回填缺失的事件/人物/政权/著作简介详情（幂等）';

    private array $stats = [
        'event_filled' => 0,
        'person_filled' => 0,
        'entity_filled' => 0,
        'work_filled' => 0,
        'skipped' => 0,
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

    private function fillEvents(array $rows): void
    {
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!$id) {
                $this->stats['skipped']++;
                continue;
            }
            $event = HistoricalEvent::find($id);
            if (!$event) {
                $this->stats['skipped']++;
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
                $event->fill($fill)->save();
                $this->stats['event_filled']++;
            }
        }
    }

    private function fillPeople(array $rows): void
    {
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!$id) {
                $this->stats['skipped']++;
                continue;
            }
            $person = HistoricalPerson::find($id);
            if (!$person) {
                $this->stats['skipped']++;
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
                $person->fill($fill)->save();
                $this->stats['person_filled']++;
            }
        }
    }

    private function fillEntities(array $rows): void
    {
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!$id) {
                $this->stats['skipped']++;
                continue;
            }
            $entity = PoliticalEntity::find($id);
            if (!$entity) {
                $this->stats['skipped']++;
                continue;
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($entity->description))) {
                $entity->description = $row['detail'];
                $entity->save();
                $this->stats['entity_filled']++;
            }
        }
    }

    private function fillWorks(array $rows): void
    {
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!$id) {
                $this->stats['skipped']++;
                continue;
            }
            $work = HistoricalWork::find($id);
            if (!$work) {
                $this->stats['skipped']++;
                continue;
            }
            if (!empty($row['detail']) && ($this->overwrite || empty($work->description))) {
                $work->description = $row['detail'];
                $work->save();
                $this->stats['work_filled']++;
            }
        }
    }
}
