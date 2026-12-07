<?php

namespace App\Console\Commands;

use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalWork;
use App\Models\History\KnowledgeRelation;
use App\Models\History\PoliticalEntity;
use App\Support\KnowledgeTypes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 重点数据增量补全命令（幂等）。
 *
 * 与 history:import 的区别：本命令只补全详情正文、参与人物、交战政权、
 * 人物-著作关联，不创建/覆盖标题、年份等既有字段，可安全反复执行。
 *
 * 用法：
 *   php artisan history:enrich                    # 导入 database/data/enrich/*.json
 *   php artisan history:enrich --file=focus-001.json
 *   php artisan history:enrich --dry-run          # 预览，不写库
 */
class EnrichFocusData extends Command
{
    protected $signature = 'history:enrich
        {--file= : 只导入指定文件，如 focus-001.json}
        {--overwrite : 覆盖已有详情正文（默认只补空白）}
        {--dry-run : 只预览，不写入数据库}';

    protected $description = '增量补全重点事件详情、参与方与人物著作关联（幂等）';

    private array $stats = [
        'event_updated' => 0,
        'belligerent_added' => 0,
        'person_link_added' => 0,
        'work_created' => 0,
        'work_link_added' => 0,
        'skipped' => 0,
    ];

    public function handle(): int
    {
        $dir = database_path('data/enrich');
        if (!is_dir($dir)) {
            $this->error("数据目录不存在：{$dir}");
            return self::FAILURE;
        }

        $file = $this->option('file');
        $files = $file ? [$file] : collect(glob($dir . '/*.json'))->map('basename')->all();
        if (!$files) {
            $this->warn('没有找到补全数据文件。');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            foreach ($files as $f) {
                $path = $dir . '/' . $f;
                if (!is_file($path)) {
                    $this->warn("跳过不存在的文件：{$f}");
                    continue;
                }
                $payload = json_decode(file_get_contents($path), true);
                if (!is_array($payload)) {
                    throw new \RuntimeException("JSON 解析失败：{$f}");
                }
                $this->line("→ 补全 {$f}");
                $this->importEvents($payload['events'] ?? []);
                $this->importPersonWorks($payload['person_works'] ?? []);
            }

            if ($dryRun) {
                DB::rollBack();
                $this->warn('dry-run：以上为预览，已回滚，未写入数据库。');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('补全失败，已回滚：' . $e->getMessage());
            return self::FAILURE;
        }

        $this->line('');
        $this->line('补全统计：');
        foreach ($this->stats as $k => $v) {
            $this->line("  {$k}: {$v}");
        }
        return self::SUCCESS;
    }

    private function importEvents(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'] ?? null;
            $event = $key
                ? HistoricalEvent::where('external_id', $key)->first()
                : (isset($row['title'], $row['start_year'])
                    ? HistoricalEvent::where('title', $row['title'])->where('start_year', $row['start_year'])->first()
                    : null);

            if (!$event) {
                $this->warn("  事件未找到，跳过：{$key}");
                $this->stats['skipped']++;
                continue;
            }

            // 默认只补空白字段；--overwrite 时用更完整的版本覆盖旧内容
            $overwrite = (bool) $this->option('overwrite');
            $fill = [];
            if (!empty($row['summary']) && $event->summary !== $row['summary']
                && ($overwrite || empty($event->summary))) {
                $fill['summary'] = $row['summary'];
            }
            if (!empty($row['detail']) && $event->detail !== $row['detail']
                && ($overwrite || empty($event->detail))) {
                $fill['detail'] = $row['detail'];
            }
            if ($fill) {
                $event->fill($fill)->save();
                $this->stats['event_updated']++;
                $this->line("  ✓ 补全事件详情：{$event->title} (id={$event->id})");
            }

            foreach ($row['belligerents'] ?? [] as $b) {
                $entity = $this->resolveEntity($b['entity'] ?? null);
                if (!$entity) {
                    $this->stats['skipped']++;
                    continue;
                }
                $desc = trim(($b['side'] ?? '') . ' · ' . ($b['role'] ?? ''), ' ·');
                if ($this->addRelation('event', $event->id, 'political_entity', $entity->id,
                    'involved_political_entity', $desc)) {
                    $this->stats['belligerent_added']++;
                }
            }

            foreach ($row['people'] ?? [] as $p) {
                $person = $this->resolvePerson($p['key'] ?? null);
                if (!$person) {
                    $this->stats['skipped']++;
                    continue;
                }
                $desc = trim(($p['side'] ?? '') . ' · ' . ($p['role'] ?? ''), ' ·');
                if ($this->addRelation('event', $event->id, 'person', $person->id, 'participated_in', $desc)) {
                    $this->stats['person_link_added']++;
                }
                // event_people 关联表（详情页 people 字段依赖它）
                DB::table('event_people')->updateOrInsert(
                    ['event_id' => $event->id, 'person_id' => $person->id],
                    ['role' => $p['role'] ?? null, 'importance' => 3, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }

    private function importPersonWorks(array $rows): void
    {
        foreach ($rows as $row) {
            $personRef = $row['person'] ?? null;
            if (is_int($personRef)) {
                $person = HistoricalPerson::find($personRef);
            } else {
                $person = HistoricalPerson::where('external_id', $personRef ?? '')->first()
                    ?: HistoricalPerson::where('name', $personRef ?? '')->first();
            }
            if (!$person) {
                $this->stats['skipped']++;
                continue;
            }

            $work = HistoricalWork::where('title', $row['work_title'])->first();
            if (!$work) {
                $work = HistoricalWork::create([
                    'title' => $row['work_title'],
                    'work_type' => $row['work_type'] ?? 'book',
                    'created_year' => $row['created_year'] ?? null,
                    'description' => $row['description'] ?? null,
                    'status' => 1,
                ]);
                $this->stats['work_created']++;
                $this->line("  ✓ 新建著作：{$work->title}");
            }

            $linkExists = DB::table('person_works')
                ->where('person_id', $person->id)->where('work_id', $work->id)->exists();
            DB::table('person_works')->updateOrInsert(
                ['person_id' => $person->id, 'work_id' => $work->id],
                ['role' => 'creator', 'created_at' => now(), 'updated_at' => now()]
            );
            if (!$linkExists) {
                $this->stats['work_link_added']++;
                $this->line("  ✓ 关联著作：{$person->name} → {$work->title}");
            }

            if (!empty($row['source'])) {
                $this->addRelation('person', $person->id, 'work', $work->id, 'created', $row['source']);
            }
        }
    }

    private function resolveEntity(?string $key): ?PoliticalEntity
    {
        if (!$key) {
            return null;
        }
        return PoliticalEntity::where('external_id', $key)->first()
            ?: PoliticalEntity::where('name', $key)->first();
    }

    private function resolvePerson(?string $key): ?HistoricalPerson
    {
        if (!$key) {
            return null;
        }
        return HistoricalPerson::where('external_id', $key)->first()
            ?: HistoricalPerson::where('name', $key)->first();
    }

    private function addRelation(
        string $sType, int $sId, string $tType, int $tId, string $type, ?string $desc
    ): bool {
        if (!KnowledgeTypes::isValidRelationType($type)) {
            return false;
        }
        $exists = KnowledgeRelation::where('source_type', $sType)->where('source_id', $sId)
            ->where('target_type', $tType)->where('target_id', $tId)
            ->where('relation_type', $type)->exists();
        if ($exists) {
            return false;
        }
        KnowledgeRelation::create([
            'source_type' => $sType,
            'source_id' => $sId,
            'target_type' => $tType,
            'target_id' => $tId,
            'relation_type' => $type,
            'description' => $desc,
            'confidence_level' => 'probable',
            'source_note' => 'history:enrich 补全',
            'status' => 1,
        ]);
        return true;
    }
}
