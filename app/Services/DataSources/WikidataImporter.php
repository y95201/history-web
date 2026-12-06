<?php

namespace App\Services\DataSources;

use App\Models\Data\DataSource;
use App\Models\Data\ExternalEntityMap;
use App\Models\Data\ImportRun;
use App\Models\Data\RawRecord;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalWork;
use App\Models\History\PoliticalEntity;
use App\Models\History\SourceReference;
use Illuminate\Support\Facades\DB;

/**
 * Wikidata 原始响应 → 标准化历史实体。
 *
 * 安全规则：
 *  - 原始响应先写入 raw_records；
 *  - 只用 QID 做跨源主键，不把中文名当作唯一键；
 *  - 同名但关键信息冲突时保留草稿，由 history:dedupe:scan 生成待合并队列；
 *  - 新建实体默认 status=0（草稿），confidence=probable，等待人工核验；
 *  - 缺少名称或坐标的记录宁可跳过，也不伪造。
 */
class WikidataImporter
{
    /** 数据集 → 内部实体类型 */
    public const DATASET_TYPES = [
        'people' => 'person',
        'places' => 'place',
        'polities' => 'political_entity',
        'entities' => 'political_entity',
        'works' => 'work',
        'events' => 'event',
        'revolutions' => 'event',
        'coups' => 'event',
        'treaties' => 'event',
        'disasters' => 'event',
    ];

    public function __construct(private readonly WikidataConnector $connector)
    {
    }

    /**
     * 实时 SPARQL 导入（小批量试点）。
     *
     * @return array<string, int>
     */
    public function import(DataSource $source, ImportRun $run, string $preset, int $limit, ?int $year = null): array
    {
        $stats = $this->emptyStats();

        $bindings = $this->connector->query($this->connector->preset($preset, $limit, $year));

        // 同一 QID 可能因多国籍/多地点等产生多行，按 QID 去重
        $bindings = $this->uniqueByQid($bindings);
        $stats['raw_fetched'] = count($bindings);

        DB::transaction(function () use ($source, $preset, $bindings, &$stats) {
            foreach ($bindings as $binding) {
                $qid = $this->qid($binding['item']['value'] ?? '');
                if (!$qid) {
                    $stats['skipped']++;
                    continue;
                }

                try {
                    $raw = RawRecord::updateOrCreate(
                        ['data_source_id' => $source->id, 'external_id' => $qid],
                        [
                            'record_type' => $preset,
                            'source_url' => 'https://www.wikidata.org/wiki/' . $qid,
                            'fetched_at' => now(),
                            'payload' => json_encode($binding, JSON_UNESCAPED_UNICODE),
                            'payload_hash' => hash('sha256', json_encode($binding)),
                            'import_status' => 'parsed',
                        ]
                    );
                    $stats['raw_stored'] += $raw->wasRecentlyCreated ? 1 : 0;

                    $result = $this->normalize($source, $preset, $binding, $qid);
                    $this->tally($stats, $result);

                    $raw->update([
                        'import_status' => $result['status'] === 'skipped' ? 'skipped' : 'normalized',
                        'normalized_entity_type' => $result['entity_id'] ? self::DATASET_TYPES[$preset] : null,
                        'normalized_entity_id' => $result['entity_id'],
                    ]);
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    RawRecord::updateOrCreate(
                        ['data_source_id' => $source->id, 'external_id' => $qid],
                        [
                            'record_type' => $preset,
                            'import_status' => 'failed',
                            'error_message' => $e->getMessage(),
                            'payload' => json_encode($binding, JSON_UNESCAPED_UNICODE),
                        ]
                    );
                }
            }
        });

        return $stats;
    }

    /**
     * 单条记录标准化。JSON 导入与实时导入共用。
     *
     * @return array{status: string, entity_id: int|null}
     */
    public function normalize(DataSource $source, string $dataset, array $binding, string $qid): array
    {
        return match ($dataset) {
            'people' => $this->normalizePerson($source, $binding, $qid),
            'places' => $this->normalizePlace($source, $binding, $qid),
            'polities', 'entities' => $this->normalizePolity($source, $binding, $qid),
            'works' => $this->normalizeWork($source, $binding, $qid),
            'events' => $this->normalizeEvent($source, $binding, $qid, 'war'),
            'revolutions' => $this->normalizeEvent($source, $binding, $qid, 'politics'),
            'coups' => $this->normalizeEvent($source, $binding, $qid, 'politics'),
            'treaties' => $this->normalizeEvent($source, $binding, $qid, 'international'),
            'disasters' => $this->normalizeEvent($source, $binding, $qid, 'disaster_health'),
            default => ['status' => 'skipped', 'entity_id' => null],
        };
    }

    /** @return array<string, int> */
    public function emptyStats(): array
    {
        return [
            'raw_fetched' => 0, 'raw_stored' => 0, 'normalized' => 0,
            'created' => 0, 'matched' => 0, 'skipped' => 0, 'failed' => 0,
        ];
    }

    /** @param array<string, int> $stats */
    public function tally(array &$stats, array $result): void
    {
        if ($result['status'] === 'skipped') {
            $stats['skipped']++;
            return;
        }

        $stats['normalized']++;
        $stats[$result['status'] === 'created' ? 'created' : 'matched']++;
    }

    /** @return array<int, array<string, mixed>> */
    public function uniqueByQid(array $bindings): array
    {
        $unique = [];
        foreach ($bindings as $binding) {
            $qid = $this->qid($binding['item']['value'] ?? '');
            if ($qid && !isset($unique[$qid])) {
                $unique[$qid] = $binding;
            }
        }

        return array_values($unique);
    }

    private function normalizePerson(DataSource $source, array $binding, string $qid): array
    {
        if ($mapped = $this->mapped($source, 'person', $qid)) {
            return ['status' => 'matched', 'entity_id' => $mapped];
        }

        $nameEn = $binding['itemLabelEn']['value'] ?? null;
        $nameZh = ($binding['itemLabel']['value'] ?? null) ?: $nameEn;
        if (!$nameZh) {
            return ['status' => 'skipped', 'entity_id' => null];
        }

        $description = $binding['itemDescription']['value']
            ?? $binding['itemDescriptionEn']['value']
            ?? null;

        $birthYear = $this->year($binding['dob']['value'] ?? null);
        $deathYear = $this->year($binding['dod']['value'] ?? null);
        $birthPlace = $binding['birthPlaceLabel']['value'] ?? null;
        $countryLabel = $binding['countryLabel']['value'] ?? null;

        $entityId = $countryLabel
            ? PoliticalEntity::where('name', $countryLabel)->value('id')
            : null;

        // 同名候选：只做线索，不直接合并
        $candidates = HistoricalPerson::where(function ($q) use ($nameZh, $nameEn) {
            $q->where('name', $nameZh);
            if ($nameEn) {
                $q->orWhere('name_en', $nameEn);
            }
        })->limit(5)->get();

        foreach ($candidates as $candidate) {
            $birthMatches = $birthYear && (int) $candidate->birth_year === (int) $birthYear;
            if ($birthMatches) {
                $this->map($source, 'person', $candidate->id, $qid, 'name', 0.900);

                return ['status' => 'matched', 'entity_id' => $candidate->id];
            }
        }

        // 同名但生卒年不一致：仍创建草稿实体，后续由 history:dedupe:scan 生成待合并队列
        $person = HistoricalPerson::create([
            'external_id' => 'wikidata:' . $qid,
            'name' => $nameZh,
            'name_en' => $nameEn,
            'gender' => null,
            'political_entity_id' => $entityId,
            'birth_year' => $birthYear,
            'death_year' => $deathYear,
            'birth_place' => $birthPlace,
            'birth_year_precision' => 'year',
            'death_year_precision' => 'year',
            'occupation' => $description ? mb_substr($description, 0, 100) : null,
            'category' => null,
            'summary' => $description,
            'importance' => 3,
            'status' => 0,
            'confidence_level' => 'probable',
        ]);

        $this->attachSource('person', $person->id, $nameZh, $qid);
        $this->map($source, 'person', $person->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $person->id];
    }

    private function normalizePlace(DataSource $source, array $binding, string $qid): array
    {
        $mapped = $this->mapped($source, 'place', $qid);
        if ($mapped) {
            $place = HistoricalPlace::find($mapped);
            if ($place && $place->latitude === null) {
                [$lat, $lng] = $this->point($binding['coord']['value'] ?? null);
                if ($lat !== null && $lng !== null) {
                    $place->update(['latitude' => $lat, 'longitude' => $lng]);
                }
            }

            return ['status' => 'matched', 'entity_id' => $mapped];
        }

        $nameEn = $binding['itemLabelEn']['value'] ?? null;
        $name = ($binding['itemLabel']['value'] ?? null) ?: $nameEn;
        if (!$name) {
            return ['status' => 'skipped', 'entity_id' => null];
        }

        [$lat, $lng] = $this->point($binding['coord']['value'] ?? null);
        $countryLabel = $binding['countryLabel']['value'] ?? null;

        $place = HistoricalPlace::create([
            'external_id' => 'wikidata:' . $qid,
            'name' => $name,
            'name_en' => $nameEn,
            'place_type' => 'other',
            'latitude' => $lat,
            'longitude' => $lng,
            'political_entity_id' => $countryLabel ? PoliticalEntity::where('name', $countryLabel)->value('id') : null,
            'description' => $binding['itemDescription']['value'] ?? null,
            'confidence_level' => 'probable',
            'status' => 0,
        ]);

        $this->attachSource('place', $place->id, $name, $qid);
        $this->map($source, 'place', $place->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $place->id];
    }

    private function normalizePolity(DataSource $source, array $binding, string $qid): array
    {
        if ($mapped = $this->mapped($source, 'political_entity', $qid)) {
            return ['status' => 'matched', 'entity_id' => $mapped];
        }

        $nameEn = $binding['itemLabelEn']['value'] ?? null;
        $name = ($binding['itemLabel']['value'] ?? null) ?: $nameEn;
        if (!$name) {
            return ['status' => 'skipped', 'entity_id' => null];
        }

        $entity = PoliticalEntity::create([
            'external_id' => 'wikidata:' . $qid,
            'name' => $name,
            'name_en' => $nameEn,
            'type' => 'state',
            'capital' => $binding['capitalLabel']['value'] ?? null,
            'start_year' => $this->year($binding['inception']['value'] ?? null),
            'end_year' => $this->year($binding['dissolved']['value'] ?? null),
            'description' => $binding['itemDescription']['value'] ?? null,
            'confidence_level' => 'probable',
            'status' => 0,
        ]);

        $this->attachSource('political_entity', $entity->id, $name, $qid);
        $this->map($source, 'political_entity', $entity->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $entity->id];
    }

    private function normalizeWork(DataSource $source, array $binding, string $qid): array
    {
        if ($mapped = $this->mapped($source, 'work', $qid)) {
            return ['status' => 'matched', 'entity_id' => $mapped];
        }

        $titleEn = $binding['itemLabelEn']['value'] ?? null;
        $title = ($binding['itemLabel']['value'] ?? null) ?: $titleEn;
        if (!$title) {
            return ['status' => 'skipped', 'entity_id' => null];
        }

        $work = HistoricalWork::create([
            'title' => $title,
            'title_en' => $titleEn,
            'work_type' => 'book',
            'created_year' => $this->year($binding['pub']['value'] ?? null),
            'year_precision' => 'year',
            'creator_display' => $binding['creatorLabel']['value'] ?? null,
            'description' => $binding['itemDescription']['value'] ?? null,
            'status' => 0,
        ]);

        // 作品表没有 external_id 列时，用映射表维持跨源主键
        $this->attachSource('work', $work->id, $title, $qid);
        $this->map($source, 'work', $work->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $work->id];
    }

    private function normalizeEvent(DataSource $source, array $binding, string $qid, string $eventType = 'war'): array
    {
        $mapped = $this->mapped($source, 'event', $qid);
        if ($mapped) {
            // 已存在的草稿在重新导入时补全坐标，不覆盖已有值
            $event = HistoricalEvent::find($mapped);
            if ($event && $event->latitude === null) {
                [$lat, $lng] = $this->point($binding['coord']['value'] ?? null);
                $own = $lat !== null;
                if ($lat === null) {
                    [$lat, $lng] = $this->point($binding['locationCoord']['value'] ?? null);
                }
                if ($lat !== null && $lng !== null) {
                    $event->update([
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'is_representative_location' => $own,
                    ]);
                }
            }

            return ['status' => 'matched', 'entity_id' => $mapped];
        }

        $titleEn = $binding['itemLabelEn']['value'] ?? null;
        $title = ($binding['itemLabel']['value'] ?? null) ?: $titleEn;
        $startYear = $this->year($binding['start']['value'] ?? null);
        if (!$title || !$startYear) {
            return ['status' => 'skipped', 'entity_id' => null];
        }

        [$lat, $lng] = $this->point($binding['coord']['value'] ?? null);
        $isEventPoint = $lat !== null;
        if ($lat === null) {
            [$lat, $lng] = $this->point($binding['locationCoord']['value'] ?? null);
        }

        $event = HistoricalEvent::create([
            'external_id' => 'wikidata:' . $qid,
            'title' => $title,
            'title_en' => $titleEn,
            'event_type' => $eventType,
            'start_year' => $startYear,
            'end_year' => $this->year($binding['end']['value'] ?? null),
            'year_precision' => 'year',
            'location_name' => $binding['locationLabel']['value'] ?? null,
            'latitude' => $lat,
            'longitude' => $lng,
            'is_representative_location' => $isEventPoint,
            'summary' => $binding['itemDescription']['value'] ?? null,
            'importance' => 3,
            'status' => 0,
            'confidence_level' => 'probable',
            'controversy_note' => 'Wikidata 军事冲突条目，尚未经过史学人工核验',
        ]);

        $this->attachSource('event', $event->id, $title, $qid);
        $this->map($source, 'event', $event->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $event->id];
    }

    private function mapped(DataSource $source, string $type, string $qid): ?int
    {
        $id = ExternalEntityMap::where('data_source_id', $source->id)
            ->where('entity_type', $type)
            ->where('external_id', $qid)
            ->value('entity_id');

        return $id ? (int) $id : null;
    }

    private function attachSource(string $entityType, int $entityId, string $title, string $qid): void
    {
        $sourceRef = SourceReference::updateOrCreate(
            ['external_id' => 'wikidata:' . $qid],
            [
                'title' => 'Wikidata: ' . $title,
                'author' => 'Wikidata contributors',
                'publisher' => 'Wikimedia Foundation',
                'source_type' => 'knowledge_base',
                'url' => 'https://www.wikidata.org/wiki/' . $qid,
                'access_notes' => 'SPARQL 采集；实体为草稿，待人工核验',
            ]
        );

        DB::table('entity_sources')->updateOrInsert(
            ['entity_type' => $entityType, 'entity_id' => $entityId, 'source_reference_id' => $sourceRef->id],
            ['note' => 'Wikidata ' . $qid, 'verified' => false, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    private function map(DataSource $source, string $type, int $entityId, string $externalId, string $method, float $confidence): void
    {
        ExternalEntityMap::updateOrCreate(
            ['data_source_id' => $source->id, 'entity_type' => $type, 'external_id' => $externalId],
            [
                'entity_id' => $entityId,
                'external_url' => 'https://www.wikidata.org/wiki/' . $externalId,
                'match_method' => $method,
                'match_confidence' => $confidence,
                'is_primary' => $method === 'external_id',
            ]
        );
    }

    private function qid(string $uri): ?string
    {
        if (preg_match('#/entity/(Q\d+)$#', $uri, $m)) {
            return $m[1];
        }

        return null;
    }

    private function year(?string $iso): ?int
    {
        if (!$iso) {
            return null;
        }

        if (preg_match('/^(-?\d{1,4})[-\/]/', $iso, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * 解析 WKT "Point(lng lat)"；非法或缺失返回 [null, null]，不伪造坐标。
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function point(?string $wkt): array
    {
        if (!$wkt || !preg_match('/POINT\(\s*(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s*\)/i', $wkt, $m)) {
            return [null, null];
        }

        $lng = (float) $m[1];
        $lat = (float) $m[2];
        if (abs($lat) > 90 || abs($lng) > 180 || (abs($lat) < 0.0001 && abs($lng) < 0.0001)) {
            return [null, null];
        }

        return [$lat, $lng];
    }
}
