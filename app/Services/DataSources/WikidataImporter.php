<?php

namespace App\Services\DataSources;

use App\Models\Data\DataSource;
use App\Models\Data\ExternalEntityMap;
use App\Models\Data\ImportRun;
use App\Models\Data\RawRecord;
use App\Models\History\HistoricalPerson;
use App\Models\History\PoliticalEntity;
use App\Models\History\SourceReference;
use Illuminate\Support\Facades\DB;

/**
 * Wikidata 原始响应 → 标准化历史实体。
 *
 * 安全规则：
 *  - 原始响应先写入 raw_records；
 *  - 只用 QID 做跨源主键，不把中文名当作唯一键；
 *  - 同名但关键信息冲突时进入 merge_candidates，不强行合并；
 *  - 新建实体默认 status=0（草稿），confidence=probable，等待人工核验。
 */
class WikidataImporter
{
    public function __construct(private readonly WikidataConnector $connector)
    {
    }

    public function import(DataSource $source, ImportRun $run, string $preset, int $limit): array
    {
        $stats = [
            'raw_fetched' => 0, 'raw_stored' => 0, 'normalized' => 0,
            'people_created' => 0, 'people_matched' => 0,
            'merge_candidates' => 0, 'skipped' => 0, 'failed' => 0,
        ];

        $sparql = $this->connector->preset($preset, $limit);
        $bindings = $this->connector->query($sparql);

        // 同一 QID 可能因多国籍/多出生地等产生多行，按 QID 去重，避免重复计数与重复标准化
        $unique = [];
        foreach ($bindings as $binding) {
            $qid = $this->qid($binding['item']['value'] ?? '');
            if ($qid && !isset($unique[$qid])) {
                $unique[$qid] = $binding;
            }
        }
        $bindings = array_values($unique);
        $stats['raw_fetched'] = count($bindings);

        DB::transaction(function () use ($source, $bindings, $preset, &$stats) {
            foreach ($bindings as $binding) {
                try {
                    $qid = $this->qid($binding['item']['value'] ?? '');
                    if (!$qid) {
                        $stats['skipped']++;
                        continue;
                    }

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
                    $stats['raw_stored']++;

                    if ($preset !== 'people') {
                        $raw->update(['import_status' => 'skipped', 'error_message' => '当前试点仅标准化人物']);
                        $stats['skipped']++;
                        continue;
                    }

                    $result = $this->normalizePerson($source, $binding, $qid);
                    $stats['normalized']++;
                    if ($result['status'] === 'created') $stats['people_created']++;
                    if ($result['status'] === 'matched') $stats['people_matched']++;
                    if ($result['status'] === 'merge_candidate') $stats['merge_candidates']++;
                    if ($result['status'] === 'skipped') $stats['skipped']++;

                    $raw->update([
                        'import_status' => $result['status'] === 'skipped' ? 'skipped' : 'normalized',
                        'normalized_entity_type' => $result['entity_id'] ? 'person' : null,
                        'normalized_entity_id' => $result['entity_id'],
                    ]);
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    RawRecord::updateOrCreate(
                        ['data_source_id' => $source->id, 'external_id' => $binding['item']['value'] ?? uniqid('bad_', true)],
                        ['record_type' => $preset, 'import_status' => 'failed', 'error_message' => $e->getMessage(), 'payload' => json_encode($binding, JSON_UNESCAPED_UNICODE)]
                    );
                }
            }
        });

        return $stats;
    }

    private function normalizePerson(DataSource $source, array $binding, string $qid): array
    {
        $nameZh = $binding['itemLabel']['value'] ?? null;
        $nameEn = $binding['itemLabelEn']['value'] ?? null;
        $description = $binding['itemDescription']['value']
            ?? $binding['itemDescriptionEn']['value']
            ?? null;
        // 无中文标签时用英文标签兜底，但不把 QID 当作名称
        $nameZh = $nameZh ?: $nameEn;

        $existingMap = ExternalEntityMap::where('data_source_id', $source->id)
            ->where('entity_type', 'person')->where('external_id', $qid)->first();
        if ($existingMap) {
            return ['status' => 'matched', 'entity_id' => $existingMap->entity_id];
        }

        $birthYear = $this->year($binding['dob']['value'] ?? null);
        $deathYear = $this->year($binding['dod']['value'] ?? null);
        $birthPlace = $binding['birthPlaceLabel']['value'] ?? null;
        $countryLabel = $binding['countryLabel']['value'] ?? null;

        $entityId = null;
        if ($countryLabel) {
            $entityId = PoliticalEntity::where('name', $countryLabel)->value('id');
        }

        // 同名候选：只做线索，不直接合并
        $candidates = HistoricalPerson::where(function ($q) use ($nameZh, $nameEn) {
            if ($nameZh) $q->orWhere('name', $nameZh);
            if ($nameEn) $q->orWhere('name_en', $nameEn);
        })->limit(5)->get();

        foreach ($candidates as $candidate) {
            $birthMatches = $birthYear && (int) $candidate->birth_year === (int) $birthYear;
            if ($birthMatches) {
                $this->map($source, 'person', $candidate->id, $qid, 'name', 0.900);
                return ['status' => 'matched', 'entity_id' => $candidate->id];
            }
        }

        // 同名但生卒年不一致：仍创建草稿实体，后续由 history:dedupe:scan 生成待合并队列，
        // 不在导入阶段强行合并，也不写入虚假的候选 ID。

        $person = HistoricalPerson::create([
            'external_id' => 'wikidata:' . $qid,
            'name' => $nameZh ?: $qid,
            'name_en' => $nameEn,
            'gender' => null,
            'political_entity_id' => $entityId,
            'birth_year' => $birthYear,
            'death_year' => $deathYear,
            'birth_place' => $birthPlace,
            'birth_year_precision' => 'year',
            'death_year_precision' => 'year',
            'occupation' => $description,
            'category' => null,
            'summary' => $description,
            'importance' => 3,
            'status' => 0,
            'confidence_level' => 'probable',
        ]);

        $sourceRef = SourceReference::updateOrCreate(
            ['external_id' => 'wikidata:' . $qid],
            [
                'title' => 'Wikidata: ' . ($nameZh ?: $qid),
                'author' => 'Wikidata contributors',
                'publisher' => 'Wikimedia Foundation',
                'source_type' => 'knowledge_base',
                'url' => 'https://www.wikidata.org/wiki/' . $qid,
                'access_notes' => 'SPARQL 采集；实体为草稿，待人工核验',
            ]
        );

        DB::table('entity_sources')->updateOrInsert(
            ['entity_type' => 'person', 'entity_id' => $person->id, 'source_reference_id' => $sourceRef->id],
            ['note' => 'Wikidata ' . $qid, 'verified' => false, 'created_at' => now(), 'updated_at' => now()]
        );

        $this->map($source, 'person', $person->id, $qid, 'external_id', 1.000);

        return ['status' => 'created', 'entity_id' => $person->id];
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
        if (!$iso) return null;
        if (preg_match('/^(-?\d{1,4})-/', $iso, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
