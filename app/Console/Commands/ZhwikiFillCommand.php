<?php

namespace App\Console\Commands;

use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalWork;
use App\Models\History\PoliticalEntity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        'id_fallback' => 0,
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
     * 按稳定业务键定位记录。
     *
     * 顺序：external_id(QID) -> 名称/标题(+创作年份) -> 英文原名 -> 自增 id。
     * 线上库与本地库 id 分配不同，QID/名称才是跨库可用的稳定键。
     *
     * 线上库存在「同一条历史的不同快照」并存的情况（例如同一次波茨坦会议
     * 既有用自定义 slug 的旧记录，也有用 QID 的新记录），此时标题匹配可能
     * 命中已有正文的那条，导致真正空白的详情页仍然没内容。
     * 因此每一级匹配都在候选里优先挑「目标字段仍为空」的记录；
     * 本级没有空白候选时才继续往下一级找，最后回退到本级最佳候选。
     *
     * 返回的是「要填充的记录列表」：
     *  * QID 命中时，库里所有同 QID 且正文为空的记录都要填（同一条历史的重复快照）
     *  * 作品按「标题 + 创作年份」命中时同理（同名同年的就是同一部作品）
     *  * 事件/人物/政权只填一条（标题可能有歧义，线上库有 12 条都叫 Treaty of Paris）
     *
     * @param string $nameCol 该表的名称/标题列（events/works=title，people/entities=name）
     * @param array $targetFields 需要被补齐的列（用于挑选空白候选）
     * @return array 待填充的记录数组
     */
    private function locateAll(string $table, array $row, string $nameCol, array $targetFields = []): array
    {
        $fallback = null;

        // 第 1 级：external_id(QID) —— 同 QID 即同一条历史，空白的一并填
        if (!empty($row['external_id'])) {
            $cands = DB::table($table)->where('external_id', $row['external_id'])->limit(50)->get();
            $blanks = $this->blankOnes($cands, $targetFields);
            if ($blanks) {
                return $blanks;
            }
            $rec = $this->pickBest($cands, $targetFields);
            if ($rec) {
                $fallback = $rec;
            }
        }

        // 第 2 级：名称/标题匹配
        $keys = [$nameCol];
        if ($nameCol !== 'name' && !empty($row['name']) && $this->hasColumn($table, 'name')) {
            $keys[] = 'name';
        }
        foreach ($keys as $col) {
            $val = $row[$col] ?? null;
            if (empty($val)) {
                continue;
            }
            // 同名作品用创作年份区分；标题与年份都相同即同一部作品，空白的一并填
            if (!empty($row['created_year']) && $col === 'title') {
                $cands = DB::table($table)->where($col, $val)
                    ->where('created_year', $row['created_year'])->limit(50)->get();
                $blanks = $this->blankOnes($cands, $targetFields);
                if ($blanks) {
                    return $blanks;
                }
                $rec = $this->pickBest($cands, $targetFields);
                if ($rec) {
                    $fallback = $fallback ?: $rec;
                }
            }
            $cands = DB::table($table)->where($col, $val)->limit(50)->get();
            $rec = $this->pickBest($cands, $targetFields);
            if ($rec) {
                if ($this->isBlank($rec, $targetFields)) {
                    return [$rec];
                }
                $fallback = $fallback ?: $rec;
            }
        }

        // 第 3 级：英文原名（用同一张表的英文列）
        $enCol = $this->hasColumn($table, 'title_en') ? 'title_en' : 'name_en';
        if (!empty($row['title_en']) && $this->hasColumn($table, $enCol)) {
            $cands = DB::table($table)->where($enCol, $row['title_en'])->limit(50)->get();
            $rec = $this->pickBest($cands, $targetFields);
            if ($rec) {
                if ($this->isBlank($rec, $targetFields)) {
                    return [$rec];
                }
                $fallback = $fallback ?: $rec;
            }
        }

        // 第 4 级：自增 id（仅当这一行没有任何强键时才用，
        // 否则跨库时可能把内容写到完全无关的记录上）
        $has_strong_key = !empty($row['external_id']) || !empty($row['name'])
            || !empty($row['title']) || !empty($row['title_en']);
        $id = (int) ($row['id'] ?? 0);
        if ($id && !$has_strong_key) {
            $rec = DB::table($table)->where('id', $id)->first();
            if ($rec) {
                $this->stats['id_fallback']++;
                return [$rec];
            }
        }

        return $fallback ? [$fallback] : [];
    }

    /**
     * 取出候选里所有「目标字段为空」的记录。
     */
    private function blankOnes($candidates, array $targetFields): array
    {
        $out = [];
        foreach ($candidates as $c) {
            if ($this->isBlank($c, $targetFields)) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /**
     * 表里是否存在某个列（避免按不存在的列查询导致 SQL 报错）。
     */
    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (!isset($cache[$key])) {
            $cache[$key] = in_array(
                $column,
                Schema::getColumnListing($table),
                true
            );
        }
        return $cache[$key];
    }

    /**
     * 从候选集合里挑一条：优先选目标字段为空的，其次取第一条。
     */
    private function pickBest($candidates, array $targetFields)
    {
        if (!$candidates || count($candidates) === 0) {
            return null;
        }
        $first = $candidates[0];
        if (!$targetFields) {
            return $first;
        }
        foreach ($candidates as $c) {
            if ($this->isBlank($c, $targetFields)) {
                return $c;
            }
        }
        return $first;
    }

    /**
     * 目标字段是否全部为空。
     */
    private function isBlank($record, array $targetFields): bool
    {
        if (!$targetFields) {
            return false;
        }
        foreach ($targetFields as $f) {
            if (!empty($record->$f)) {
                return false;
            }
        }
        return true;
    }

    private function fillEvents(array $rows): void
    {
        foreach ($rows as $row) {
            $events = $this->locateAll('historical_events', $row, 'title', ['detail']);
            if (!$events) {
                $this->stats['not_found']++;
                continue;
            }
            foreach ($events as $event) {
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
    }

    private function fillPeople(array $rows): void
    {
        foreach ($rows as $row) {
            $people = $this->locateAll('historical_people', $row, 'name', ['biography']);
            if (!$people) {
                $this->stats['not_found']++;
                continue;
            }
            foreach ($people as $person) {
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
    }

    private function fillEntities(array $rows): void
    {
        foreach ($rows as $row) {
            $entities = $this->locateAll('political_entities', $row, 'name', ['description']);
            if (!$entities) {
                $this->stats['not_found']++;
                continue;
            }
            foreach ($entities as $entity) {
                if (!empty($row['detail']) && ($this->overwrite || empty($entity->description))) {
                    DB::table('political_entities')->where('id', $entity->id)
                        ->update(['description' => $row['detail']]);
                    $this->stats['entity_filled']++;
                }
            }
        }
    }

    private function fillWorks(array $rows): void
    {
        foreach ($rows as $row) {
            $works = $this->locateAll('historical_works', $row, 'title', ['description']);
            if (!$works) {
                $this->stats['not_found']++;
                continue;
            }
            foreach ($works as $work) {
                if (!empty($row['detail']) && ($this->overwrite || empty($work->description))) {
                    DB::table('historical_works')->where('id', $work->id)
                        ->update(['description' => $row['detail']]);
                    $this->stats['work_filled']++;
                }
            }
        }
    }
}
