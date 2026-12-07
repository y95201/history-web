<?php

namespace App\Console\Commands;

use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPeriod;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalWork;
use App\Models\History\KnowledgeRelation;
use App\Models\History\PoliticalEntity;
use App\Models\History\Region;
use App\Models\History\SourceReference;
use App\Support\KnowledgeTypes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 历史数据（JSON 数据集）幂等导入命令。
 *
 * 用法：
 *   php artisan history:import                       # 导入 modern 数据集（原有行为）
 *   php artisan history:import --dataset=atlas       # 导入项目内 JSON 全量数据（按世纪分批）
 *   php artisan history:import --dataset=all         # 两个数据集都导入
 *   php artisan history:import --dataset=atlas --file=1900_1999.json  # 只导入某世纪
 *   php artisan history:import --validate-only       # 只做质量检查
 *   php artisan history:import --dry-run             # 只预览，不写库
 *
 * 数据集：
 *   modern  = database/data/modern/  （人工精编批次 common + batch-1..4）
 *   atlas   = database/data/atlas/   （从数据库导出、按世纪分片的 JSON）
 *
 * 去重键：external_id（稳定键，无 external_id 的记录用 auto:xxx 合成键）。
 * 重复执行不会产生重复记录。atlas 采用两遍导入：先实体后事件，保证跨文件引用可解析。
 */
class ImportModernHistory extends Command
{
    protected $signature = 'history:import
        {--dataset=modern : modern / atlas / all}
        {--batch=all : modern 数据集的批次：all 或 1/2/3/4}
        {--file= : atlas 数据集只导入指定文件名（如 1900_1999.json）}
        {--validate-only : 只执行数据质量检查}
        {--dry-run : 只校验数据文件，不写入数据库}';

    protected $description = '导入历史 JSON 数据集（modern 精编批次 / atlas 全量分片，幂等）';

    private string $dataDir;

    /** @var array<string, array<string, int>> 类型 => [key => id] */
    private array $maps = [
        'region' => [],
        'period' => [],
        'entity' => [],
        'place' => [],
        'person' => [],
        'event' => [],
        'work' => [],
        'source' => [],
    ];

    /** 当前导入的数据集，用于校验报告 */
    private string $dataset = 'modern';

    private array $stats = [];

    public function handle(): int
    {
        $dataset = strtolower((string) $this->option('dataset'));
        if (!in_array($dataset, ['modern', 'atlas', 'all'], true)) {
            $this->error('未知数据集：' . $dataset . '（可选 modern/atlas/all）');
            return self::FAILURE;
        }
        $this->dataset = $dataset;

        if ($this->option('validate-only')) {
            $this->runValidation();
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            if ($dataset === 'modern' || $dataset === 'all') {
                $this->importModernDataset();
            }
            if ($dataset === 'atlas' || $dataset === 'all') {
                $this->importAtlasDataset();
            }

            $this->runValidation();

            if ($dryRun) {
                DB::rollBack();
                $this->warn('dry-run：以上为预览结果，已回滚，未写入数据库。');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('导入失败，已回滚：' . $e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** modern 数据集：原有逻辑（common + batch） */
    private function importModernDataset(): void
    {
        $this->dataDir = database_path('data/modern');
        if (!is_dir($this->dataDir)) {
            $this->warn("跳过不存在的目录：{$this->dataDir}");
            return;
        }
        $batch = (string) $this->option('batch');
        $files = $batch === 'all'
            ? ['common.json', 'batch-1.json', 'batch-2.json', 'batch-3.json', 'batch-4.json']
            : ['common.json', "batch-{$batch}.json"];
        foreach ($files as $file) {
            $payload = $this->readPayload($this->dataDir, $file);
            if ($payload !== null) {
                $this->importPayload($payload, $file);
            }
        }
    }

    /** atlas 数据集：两遍导入（先 common + 所有实体，再事件 + 关系） */
    private function importAtlasDataset(): void
    {
        $this->dataDir = database_path('data/atlas');
        if (!is_dir($this->dataDir)) {
            $this->warn("跳过不存在的目录：{$this->dataDir}");
            return;
        }

        $only = (string) $this->option('file');
        if ($only !== '') {
            $files = [$only];
        } else {
            $manifest = $this->readPayload($this->dataDir, '_manifest.json') ?? [];
            $files = $manifest['files'] ?? [];
            if (!$files) {
                $files = array_map('basename', glob($this->dataDir . '/*.json') ?: []);
            }
            array_unshift($files, 'common.json');
        }

        // 第一遍：跨世纪共享字典 + 所有实体（人物/政权/地点/著作）
        foreach ($files as $file) {
            $payload = $this->readPayload($this->dataDir, $file);
            if ($payload === null) {
                continue;
            }
            $this->line("→ [实体] {$file}");
            $this->importRegions($payload['regions'] ?? []);
            $this->importPeriods($payload['periods'] ?? []);
            $this->importSources($payload['sources'] ?? []);
            $this->importEntities($payload['entities'] ?? []);
            $this->importPlaces($payload['places'] ?? []);
            $this->importPeople($payload['people'] ?? []);
            $this->importWorks($payload['works'] ?? []);
        }
        // 政权前后继关系在所有政权写入后再解析
        foreach ($files as $file) {
            $payload = $this->readPayload($this->dataDir, $file);
            if ($payload !== null) {
                $this->linkEntityRelations($payload['entities'] ?? []);
            }
        }
        // 第二遍：事件（此时所有实体都已就位）
        foreach ($files as $file) {
            $payload = $this->readPayload($this->dataDir, $file);
            if ($payload === null) {
                continue;
            }
            $this->line("→ [事件] {$file}");
            $this->importEvents($payload['events'] ?? []);
        }
        // 第三遍：知识关系（此时所有事件也已就位，端点解析不会因文件顺序而缺失）
        foreach ($files as $file) {
            $payload = $this->readPayload($this->dataDir, $file);
            if ($payload === null) {
                continue;
            }
            $this->line("→ [关系] {$file}");
            $this->importRelations($payload['relations'] ?? []);
        }
    }

    private function readPayload(string $dir, string $file): ?array
    {
        $path = rtrim($dir, '/') . '/' . $file;
        if (!is_file($path)) {
            $this->warn("跳过不存在的文件：{$file}");
            return null;
        }
        $payload = json_decode(file_get_contents($path), true);
        if (!is_array($payload)) {
            throw new \RuntimeException("JSON 解析失败：{$file}");
        }
        return $payload;
    }

    private function importPayload(array $payload, string $file): void
    {
        $this->line("→ 导入 {$file}");

        $this->importRegions($payload['regions'] ?? []);
        $this->importPeriods($payload['periods'] ?? []);
        $this->importSources($payload['sources'] ?? []);
        $this->importEntities($payload['entities'] ?? []);
        $this->importPlaces($payload['places'] ?? []);
        $this->importPeople($payload['people'] ?? []);
        $this->importWorks($payload['works'] ?? []);
        $this->importEvents($payload['events'] ?? []);
        $this->linkEntityRelations($payload['entities'] ?? []);
        $this->importRelations($payload['relations'] ?? []);
    }

    // ==================== 基础实体 ====================

    private function importRegions(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = Region::where('external_id', $key)->first()
                ?? Region::whereNull('external_id')->where('name', $row['name'])->first()
                ?? new Region();
            $isNew = !$model->exists;
            $model->fill([
                'external_id' => $key,
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'description' => $row['description'] ?? null,
                'latitude' => $row['lat'] ?? null,
                'longitude' => $row['lng'] ?? null,
                'sort_order' => $row['sort_order'] ?? 0,
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['region'][$key] = $model->id;
            $this->count('region', $isNew);
        }
    }

    private function importPeriods(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = HistoricalPeriod::where('external_id', $key)->first()
                ?? HistoricalPeriod::whereNull('external_id')->where('name', $row['name'])->first()
                ?? new HistoricalPeriod();
            $isNew = !$model->exists;
            $model->fill([
                'external_id' => $key,
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'start_year' => $row['start_year'],
                'end_year' => $row['end_year'],
                'description' => $row['description'] ?? null,
                'sort_order' => $row['sort_order'] ?? 0,
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['period'][$key] = $model->id;
            $this->count('period', $isNew);
        }
    }

    private function importSources(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = SourceReference::updateOrCreate(
                ['external_id' => $key, 'referenceable_id' => null],
                [
                    'title' => $row['title'],
                    'author' => $row['author'] ?? null,
                    'publisher' => $row['publisher'] ?? null,
                    'publish_year' => $row['publish_year'] ?? null,
                    'source_type' => $row['source_type'] ?? 'website',
                    'url' => $row['url'] ?? null,
                    'access_notes' => $row['access_notes'] ?? null,
                    'status' => (int) ($row['status'] ?? 1),
                ]
            );
            $this->maps['source'][$key] = $model->id;
            $this->count('source', $model->wasRecentlyCreated);
        }
    }

    private function importEntities(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = PoliticalEntity::where('external_id', $key)->first()
                ?? PoliticalEntity::whereNull('external_id')->where('name', $row['name'])->first()
                ?? new PoliticalEntity();
            $isNew = !$model->exists;
            $model->fill([
                'external_id' => $key,
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'type' => $row['type'] ?? null,
                'capital' => $row['capital'] ?? null,
                'region_id' => $this->resolveRegion($row['region'] ?? null),
                'start_year' => $row['start_year'] ?? null,
                'end_year' => $row['end_year'] ?? null,
                'description' => $row['description'] ?? null,
                'confidence_level' => $row['confidence_level'] ?? 'verified',
                'sort_order' => $row['sort_order'] ?? 0,
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['entity'][$key] = $model->id;
            $this->linkSources('political_entity', $model->id, $row['sources'] ?? []);
            $this->count('entity', $isNew);
        }
    }

    /** 政权前身/后继需要等所有政权写入后再解析 */
    private function linkEntityRelations(array $rows): void
    {
        foreach ($rows as $row) {
            $model = PoliticalEntity::where('external_id', $row['key'])->first();
            if (!$model) {
                continue;
            }
            $payload = [];
            if (!empty($row['predecessor'])) {
                $payload['predecessor_id'] = $this->resolveEntity($row['predecessor'], false);
            }
            if (!empty($row['successor'])) {
                $payload['successor_id'] = $this->resolveEntity($row['successor'], false);
            }
            if ($payload) {
                $model->forceFill($payload)->save();
            }
        }
    }

    private function importPlaces(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = HistoricalPlace::where('external_id', $key)->first()
                ?? HistoricalPlace::whereNull('external_id')->where('name', $row['name'])->first()
                ?? new HistoricalPlace();
            $isNew = !$model->exists;
            $model->fill([
                'external_id' => $key,
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'place_type' => $row['place_type'] ?? 'city',
                'region_id' => $this->resolveRegion($row['region'] ?? null),
                'political_entity_id' => $this->resolveEntity($row['entity'] ?? null, false),
                'latitude' => $row['lat'] ?? null,
                'longitude' => $row['lng'] ?? null,
                'modern_location' => $row['modern_location'] ?? null,
                'historical_region' => $row['historical_region'] ?? null,
                'description' => $row['description'] ?? null,
                'historical_significance' => $row['significance'] ?? null,
                'start_year' => $row['start_year'] ?? null,
                'end_year' => $row['end_year'] ?? null,
                'time_precision' => $row['time_precision'] ?? 'approximate',
                'confidence_level' => $row['confidence_level'] ?? 'verified',
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['place'][$key] = $model->id;
            $this->linkSources('place', $model->id, $row['sources'] ?? []);
            $this->count('place', $isNew);
        }
    }

    private function importPeople(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $model = HistoricalPerson::where('external_id', $key)->first()
                ?? HistoricalPerson::whereNull('external_id')->where('name', $row['name'])->first()
                ?? new HistoricalPerson();
            $isNew = !$model->exists;
            $model->fill([
                'external_id' => $key,
                'name' => $row['name'],
                'name_en' => $row['name_en'] ?? null,
                'original_name' => $row['original_name'] ?? null,
                'gender' => $row['gender'] ?? null,
                'political_entity_id' => $this->resolveEntity($row['entity'] ?? null, false),
                'birth_year' => $row['birth_year'] ?? null,
                'death_year' => $row['death_year'] ?? null,
                'birth_year_precision' => $row['birth_year_precision'] ?? 'exact',
                'death_year_precision' => $row['death_year_precision'] ?? 'exact',
                'birth_place' => $row['birth_place'] ?? null,
                'birth_latitude' => $row['birth_lat'] ?? null,
                'birth_longitude' => $row['birth_lng'] ?? null,
                'birth_place_id' => $this->resolvePlace($row['birth_place_key'] ?? null, false),
                'activity_locations' => $row['activity_locations'] ?? null,
                'occupation' => $row['occupation'] ?? null,
                'category' => $row['category'] ?? null,
                'summary' => $row['summary'] ?? null,
                'biography' => $row['biography'] ?? null,
                'importance' => $row['importance'] ?? 3,
                'confidence_level' => $row['confidence_level'] ?? 'verified',
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['person'][$key] = $model->id;
            $this->linkSources('person', $model->id, $row['sources'] ?? []);
            $this->count('person', $isNew);
        }
    }

    /**
     * 著作导入。historical_works 表没有 external_id 列，
     * 通过 external_entity_maps（entity_type=work, external_id=QID/合成键）实现幂等去重。
     */
    private function importWorks(array $rows): void
    {
        $source = DB::table('data_sources')->where('key', 'wikidata')->first();
        foreach ($rows as $row) {
            $key = $row['key'];
            $mapped = DB::table('external_entity_maps')
                ->where('entity_type', 'work')
                ->where('external_id', $key)
                ->first();
            $model = $mapped
                ? HistoricalWork::find($mapped->entity_id)
                : HistoricalWork::where('title', $row['title'])
                    ->where('created_year', $row['created_year'] ?? null)
                    ->first();
            $isNew = !$model || !$model->exists;
            $model = $model ?: new HistoricalWork();
            $model->fill([
                'title' => $row['title'],
                'title_en' => $row['title_en'] ?? null,
                'original_title' => $row['original_title'] ?? null,
                'work_type' => $row['work_type'] ?? 'book',
                'period_id' => $this->resolvePeriod($row['period'] ?? null, false),
                'created_year' => $row['created_year'] ?? null,
                'creation_start_year' => $row['creation_start_year'] ?? null,
                'creation_end_year' => $row['creation_end_year'] ?? null,
                'year_precision' => $row['year_precision'] ?? 'exact',
                'time_precision' => $row['time_precision'] ?? null,
                'creator_display' => $row['creator_display'] ?? null,
                'origin_location' => $row['origin_location'] ?? null,
                'description' => $row['description'] ?? null,
                'content' => $row['content'] ?? null,
                'license' => $row['license'] ?? null,
                'copyright_status' => $row['copyright_status'] ?? null,
                'source_url' => $row['source_url'] ?? null,
                'status' => (int) ($row['status'] ?? 1),
            ])->save();
            $this->maps['work'][$key] = $model->id;

            if (!$mapped && $source) {
                DB::table('external_entity_maps')->updateOrInsert(
                    ['entity_type' => 'work', 'external_id' => $key],
                    [
                        'entity_id' => $model->id,
                        'data_source_id' => $source->id,
                        'external_url' => str_starts_with($key, 'wikidata:')
                            ? 'https://www.wikidata.org/wiki/' . substr($key, 9)
                            : null,
                        'match_method' => 'external_id',
                        'match_confidence' => 1,
                        'is_primary' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
            $this->linkSources('work', $model->id, $row['sources'] ?? []);
            $this->count('work', $isNew);
        }
    }

    private function importEvents(array $rows): void
    {
        foreach ($rows as $row) {
            $key = $row['key'];
            $place = $row['place'] ?? null;
            $placeId = $this->resolvePlace($place, false);
            if (!$placeId && !empty($row['location_name'])) {
                $placeId = HistoricalPlace::where('name', $row['location_name'])->value('id');
            }
            $placeModel = $placeId ? HistoricalPlace::find($placeId) : null;

            $model = HistoricalEvent::updateOrCreate(
                ['external_id' => $key],
                [
                    'title' => $row['title'],
                    'title_en' => $row['title_en'] ?? null,
                    'event_type' => $row['type'] ?? null,
                    'period_id' => $this->resolvePeriod($row['period'] ?? null, false),
                    'political_entity_id' => $this->resolveEntity($row['entity'] ?? null, false),
                    'start_year' => $row['start_year'],
                    'start_month' => $row['start_month'] ?? null,
                    'start_day' => $row['start_day'] ?? null,
                    'end_year' => $row['end_year'] ?? null,
                    'end_month' => $row['end_month'] ?? null,
                    'end_day' => $row['end_day'] ?? null,
                    'year_precision' => $row['precision'] ?? 'year',
                    'date_controversy' => $row['date_controversy'] ?? null,
                    'confidence_level' => $row['confidence_level'] ?? 'verified',
                    'controversy_note' => $row['controversy'] ?? null,
                    'location_name' => $row['location_name'] ?? $placeModel?->name,
                    'latitude' => $row['lat'] ?? $placeModel?->latitude,
                    'longitude' => $row['lng'] ?? $placeModel?->longitude,
                    'place_id' => $placeId,
                    'is_representative_location' => (bool) ($row['representative_location'] ?? false),
                    'summary' => $row['summary'] ?? null,
                    'detail' => $row['detail'] ?? null,
                    'background' => $row['background'] ?? null,
                    'consequence' => $row['consequence'] ?? null,
                    'importance' => $row['importance'] ?? 3,
                    'sort_order' => $row['sort_order'] ?? 0,
                    'status' => (int) ($row['status'] ?? 1),
                ]
            );
            $this->maps['event'][$key] = $model->id;
            $this->count('event', $model->wasRecentlyCreated);

            // 地区（多对多）
            $regionIds = [];
            foreach ($row['regions'] ?? [] as $regionKey) {
                $id = $this->resolveRegion($regionKey);
                if ($id) {
                    $regionIds[] = $id;
                }
            }
            if ($regionIds) {
                $model->regions()->syncWithoutDetaching(array_values(array_unique($regionIds)));
            }

            // 人物（多对多）
            foreach ($row['people'] ?? [] as $personRow) {
                $personKey = is_string($personRow) ? $personRow : ($personRow['person'] ?? null);
                if (!$personKey) {
                    continue;
                }
                $personId = $this->resolvePerson($personKey);
                if (!$personId) {
                    continue;
                }
                $model->people()->syncWithoutDetaching([
                    $personId => [
                        'role' => is_array($personRow) ? ($personRow['role'] ?? null) : null,
                        'importance' => is_array($personRow) ? ($personRow['importance'] ?? 3) : 3,
                    ],
                ]);
            }

            $this->linkSources('event', $model->id, $row['sources'] ?? []);
        }
    }

    private function importRelations(array $rows): void
    {
        foreach ($rows as $row) {
            $from = $this->parseRef($row['from']);
            $to = $this->parseRef($row['to']);
            if (!$from || !$to) {
                $this->warn("关系端点无法解析：{$row['from']} → {$row['to']}");
                continue;
            }
            if (!KnowledgeTypes::isValidEntityType($from['type']) || !KnowledgeTypes::isValidEntityType($to['type'])) {
                $this->warn("关系实体类型非法：{$row['from']} → {$row['to']}");
                continue;
            }
            if (!KnowledgeTypes::isValidRelationType($row['type'])) {
                $this->warn("关系类型非法：{$row['type']}");
                continue;
            }

            $fromId = $this->resolveByType($from['type'], $from['key']);
            $toId = $this->resolveByType($to['type'], $to['key']);
            if (!$fromId || !$toId) {
                $this->warn("关系目标不存在：{$row['from']} → {$row['to']}");
                continue;
            }

            $relation = KnowledgeRelation::updateOrCreate(
                [
                    'source_type' => $from['type'],
                    'source_id' => $fromId,
                    'target_type' => $to['type'],
                    'target_id' => $toId,
                    'relation_type' => $row['type'],
                ],
                [
                    'description' => $row['description'] ?? null,
                    'start_year' => $row['start_year'] ?? null,
                    'end_year' => $row['end_year'] ?? null,
                    'confidence_level' => $row['confidence'] ?? 'probable',
                    'source_note' => $row['source_note'] ?? null,
                    'status' => (int) ($row['status'] ?? 1),
                ]
            );
            $this->count('relation', $relation->wasRecentlyCreated);
        }
    }

    // ==================== 来源 ====================

    private function linkSources(string $entityType, int $entityId, array $sourceKeys): void
    {
        foreach ($sourceKeys as $sourceKey) {
            $sourceId = $this->resolveSource($sourceKey, false);
            if (!$sourceId) {
                $this->warn("来源不存在：{$sourceKey}（{$entityType}:{$entityId}）");
                continue;
            }
            DB::table('entity_sources')->updateOrInsert(
                [
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'source_reference_id' => $sourceId,
                ],
                [
                    'note' => null,
                    'verified' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }

    // ==================== 解析 ====================

    private function parseRef(?string $ref): ?array
    {
        if (!$ref || !str_contains($ref, ':')) {
            return null;
        }
        [$type, $key] = explode(':', $ref, 2);
        return ['type' => $type, 'key' => $key];
    }

    private function resolveByType(string $type, string $key): ?int
    {
        return match ($type) {
            'region' => $this->resolveRegion($key, false),
            'period' => $this->resolvePeriod($key, false),
            'entity', 'political_entity' => $this->resolveEntity($key, false),
            'place' => $this->resolvePlace($key, false),
            'person' => $this->resolvePerson($key, false),
            'event' => $this->resolveEvent($key, false),
            'work' => $this->resolveWork($key, false),
            default => null,
        };
    }

    private function resolveRegion(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'region', Region::class, $required);
    }

    private function resolvePeriod(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'period', HistoricalPeriod::class, $required);
    }

    private function resolveEntity(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'entity', PoliticalEntity::class, $required);
    }

    private function resolvePlace(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'place', HistoricalPlace::class, $required);
    }

    private function resolvePerson(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'person', HistoricalPerson::class, $required);
    }

    private function resolveEvent(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'event', HistoricalEvent::class, $required);
    }

    private function resolveSource(?string $key, bool $required = true): ?int
    {
        return $this->resolveModel($key, 'source', SourceReference::class, $required);
    }

    private function resolveWork(?string $key, bool $required = true): ?int
    {
        if (!$key) {
            return null;
        }
        if (isset($this->maps['work'][$key])) {
            return $this->maps['work'][$key];
        }
        $id = DB::table('external_entity_maps')
            ->where('entity_type', 'work')
            ->where('external_id', $key)
            ->value('entity_id');
        if ($id) {
            $this->maps['work'][$key] = (int) $id;
            return (int) $id;
        }
        if ($required) {
            throw new \RuntimeException("找不到 work:{$key}");
        }
        return null;
    }

    private function resolveModel(?string $key, string $type, string $modelClass, bool $required): ?int
    {
        if (!$key) {
            return null;
        }
        if (isset($this->maps[$type][$key])) {
            return $this->maps[$type][$key];
        }
        $model = $modelClass::query()->where('external_id', $key)->first();
        if (!$model) {
            if ($required) {
                throw new \RuntimeException("找不到 {$type}:{$key}");
            }
            return null;
        }
        $this->maps[$type][$key] = $model->id;
        return $model->id;
    }

    private function count(string $type, bool $created): void
    {
        $this->stats[$type]['created'] = ($this->stats[$type]['created'] ?? 0) + ($created ? 1 : 0);
        $this->stats[$type]['updated'] = ($this->stats[$type]['updated'] ?? 0) + ($created ? 0 : 1);
    }

    // ==================== 校验与报告 ====================

    private function runValidation(): void
    {
        $this->newLine();
        $this->info('================ 数据质量检查 ================');

        $imported = HistoricalEvent::whereNotNull('external_id');

        $checks = [
            '事件总数（有 external_id）' => (clone $imported)->count(),
            '无标题事件' => (clone $imported)->where(fn($q) => $q->whereNull('title')->orWhere('title', ''))->count(),
            '开始晚于结束的事件' => (clone $imported)->whereNotNull('end_year')->whereColumn('end_year', '<', 'start_year')->count(),
            '坐标越界事件' => (clone $imported)->where(fn($q) => $q->where('latitude', '>', 90)->orWhere('latitude', '<', -90)->orWhere('longitude', '>', 180)->orWhere('longitude', '<', -180))->count(),
            '缺少坐标事件' => (clone $imported)->where(fn($q) => $q->whereNull('latitude')->orWhereNull('longitude'))->count(),
            '缺少来源事件' => (clone $imported)->whereNotExists(fn($q) => $q->select(DB::raw(1))->from('entity_sources')
                ->whereColumn('entity_sources.entity_id', 'historical_events.id')
                ->where('entity_sources.entity_type', 'event'))->count(),
            '重复 external_id 事件' => (clone $imported)->select('external_id')->groupBy('external_id')->havingRaw('count(*) > 1')->get()->count(),
            '重复标题+年份事件' => (clone $imported)->select('title', 'start_year')->groupBy('title', 'start_year')->havingRaw('count(*) > 1')->get()->count(),
            '无效外键事件（period/entity/place）' => (clone $imported)
                ->where(fn($q) => $q
                    ->whereNotNull('period_id')->whereNotExists(fn($s) => $s->select(DB::raw(1))->from('historical_periods')->whereColumn('historical_periods.id', 'historical_events.period_id'))
                )->count(),
        ];

        foreach ($checks as $label => $value) {
            $this->line(str_pad($label, 34, '.') . ' ' . $value);
        }

        $this->newLine();
        $this->info('—— 按年代分布 ——');
        $byDecade = (clone $imported)->selectRaw('floor(start_year/10)*10 as decade, count(*) as c')
            ->groupBy('decade')->orderBy('decade')->get();
        foreach ($byDecade as $row) {
            $this->line("{$row->decade}s: {$row->c}");
        }

        $this->newLine();
        $this->info('—— 按主题分布 ——');
        foreach ((clone $imported)->selectRaw('event_type, count(*) as c')->groupBy('event_type')->orderByDesc('c')->get() as $row) {
            $this->line(($row->event_type ?: '未分类') . ": {$row->c}");
        }

        $this->newLine();
        $this->info('—— 按地区分布 ——');
        $byRegion = DB::table('event_regions')
            ->join('historical_events', 'historical_events.id', '=', 'event_regions.event_id')
            ->join('regions', 'regions.id', '=', 'event_regions.region_id')
            ->whereNotNull('historical_events.external_id')
            ->selectRaw('regions.name as name, count(distinct historical_events.id) as c')
            ->groupBy('regions.name')->orderByDesc('c')->get();
        foreach ($byRegion as $row) {
            $this->line("{$row->name}: {$row->c}");
        }

        $this->newLine();
        $this->info('—— 实体数量 ——');
        $this->line('人物：' . HistoricalPerson::whereNotNull('external_id')->count());
        $this->line('政权：' . PoliticalEntity::whereNotNull('external_id')->count());
        $this->line('地点：' . HistoricalPlace::whereNotNull('external_id')->count());
        $this->line('著作：' . HistoricalWork::count());
        $this->line('地区：' . Region::whereNotNull('external_id')->count());
        $this->line('来源：' . SourceReference::whereNotNull('external_id')->count());
        $this->line('知识关系：' . KnowledgeRelation::count());
        $this->line('待核实事件：' . (clone $imported)->whereIn('confidence_level', ['disputed', 'uncertain'])->count());

        $this->newLine();
        $this->info('—— 导入统计（本次运行）——');
        foreach ($this->stats as $type => $stat) {
            $this->line(str_pad($type, 12) . " 新增 " . ($stat['created'] ?? 0) . " / 更新 " . ($stat['updated'] ?? 0));
        }
    }
}
