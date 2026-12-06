<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\PoliticalEntity;
use App\Models\History\SourceReference;
use App\Services\DataSources\WikidataConnector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 为指定年份范围内的 Wikidata 军事冲突补齐关系：
 *   参与者(P710) → 人物/政权
 *   发生地(P276) → 地点（并设置事件坐标与 place_id）
 *   所属冲突(P361) → 事件
 *
 * 只建立关系，不修改事件正文；目标实体缺失时不臆造（政权需要有确切起始年才创建）。
 */
class WikidataEventRelations extends Command
{
    protected $signature = 'history:wikidata:relations
        {--from=1939 : 起始年份}
        {--to=1945 : 结束年份}
        {--link-titles : 尝试用事件标题匹配 Wikidata 条目，为无 QID 的事件补关系}
        {--map=* : 手工指定映射，格式 事件ID:QID，可重复传入}
        {--publish-targets : 一并发布被引用的目标实体（默认只关联，不改变其发布状态）}';

    protected $description = '补齐 Wikidata 事件的人物/地点/政权/所属冲突关系';

    public function handle(WikidataConnector $connector): int
    {
        $from = (int) $this->option('from');
        $to = (int) $this->option('to');
        $publishTargets = (bool) $this->option('publish-targets');
        $source = DataSource::where('key', 'wikidata')->firstOrFail();

        $this->line('查询 Wikidata 关系数据…');
        $events = HistoricalEvent::query()
            ->whereNull('deleted_at')
            ->whereBetween('start_year', [$from, $to])
            ->get();

        $eventByQid = [];
        foreach ($events as $event) {
            if (preg_match('/^wikidata:(Q\d+)$/', (string) $event->external_id, $m)) {
                $eventByQid[$m[1]] = $event;
            }
        }

        if ($this->option('link-titles')) {
            $this->linkByTitle($connector, $events, $eventByQid);
        }

        foreach ((array) $this->option('map') as $pair) {
            if (!preg_match('/^(\d+):(Q\d+)$/', (string) $pair, $m)) {
                continue;
            }
            $event = $events->firstWhere('id', (int) $m[1]);
            if ($event && !isset($eventByQid[$m[2]])) {
                $eventByQid[$m[2]] = $event;
                $this->saveMap($event->id, $m[2], 'manual', 1.000);
                $this->line("手工映射：事件 {$event->id} → {$m[2]}");
            }
        }

        $qids = array_keys($eventByQid);
        $rows = [];
        foreach (array_chunk($qids, 20) as $chunk) {
            $rows = array_merge($rows, $this->fetchRows($connector, $chunk));
            sleep(1);
        }
        $this->line('涉及事件 ' . count($qids) . ' 个，返回 ' . count($rows) . ' 行，开始聚合…');

        $grouped = [];
        foreach ($rows as $row) {
            $qid = $this->qid($row['item']['value'] ?? '');
            if (!$qid) {
                continue;
            }
            $grouped[$qid] ??= ['participants' => [], 'locations' => [], 'partOf' => [], 'countries' => []];
            foreach (['participant', 'location', 'partOf', 'country'] as $key) {
                $target = $this->qid($row[$key]['value'] ?? '');
                if (!$target) {
                    continue;
                }
                $label = $row[$key . 'Label']['value'] ?? ($row[$key . 'LabelEn']['value'] ?? null);
                $bucket = match ($key) {
                    'participant' => 'participants',
                    'location' => 'locations',
                    'country' => 'countries',
                    default => 'partOf',
                };
                $grouped[$qid][$bucket][$target] ??= [
                    'label' => $label,
                    'label_en' => $row[$key . 'LabelEn']['value'] ?? null,
                    'coord' => $row['locationCoord']['value'] ?? null,
                    'human' => isset($row['isHuman']),
                    'start' => $row['partOfStart']['value'] ?? null,
                    'countryStart' => $row['countryStart']['value'] ?? null,
                ];
            }
        }

        $stats = ['events' => 0, 'people' => 0, 'polities' => 0, 'places' => 0, 'part_of' => 0, 'skipped' => 0];

        foreach ($grouped as $qid => $data) {
            $event = $eventByQid[$qid] ?? null;
            if (!$event) {
                continue;
            }
            $stats['events']++;
            $sourceRefId = SourceReference::where('external_id', 'wikidata:' . $qid)->value('id');

            foreach ($data['participants'] as $targetQid => $info) {
                if (!$info['label']) {
                    $stats['skipped']++;
                    continue;
                }

                if ($info['human']) {
                    $person = HistoricalPerson::firstOrCreate(
                        ['external_id' => 'wikidata:' . $targetQid],
                        [
                            'name' => $info['label'],
                            'status' => $publishTargets ? 1 : 0,
                            'confidence_level' => 'probable',
                        ]
                    );
                    $this->relate('person', $person->id, 'event', $event->id, 'participated_in', $event, $sourceRefId);
                    $stats['people']++;
                } else {
                    $polity = PoliticalEntity::where('external_id', 'wikidata:' . $targetQid)->first()
                        ?? PoliticalEntity::where('name', $info['label'])->first();
                    if (!$polity) {
                        $stats['skipped']++;
                        continue;
                    }
                    if ($publishTargets && !$polity->status) {
                        $polity->update(['status' => 1]);
                    }
                    $this->relate('event', $event->id, 'political_entity', $polity->id, 'involved_political_entity', $event, $sourceRefId);
                    $stats['polities']++;
                }
            }

            // 事件所属国家（P17）也作为政权关联
            foreach ($data['countries'] as $targetQid => $info) {
                if (!$info['label']) {
                    $stats['skipped']++;
                    continue;
                }
                $polity = PoliticalEntity::where('external_id', 'wikidata:' . $targetQid)->first()
                    ?? PoliticalEntity::where('name', $info['label'])->first();
                if (!$polity) {
                    // 用 Wikidata 起始年（P571）作为建国年，缺失则留空，不做推测
                    $polity = PoliticalEntity::create([
                        'external_id' => 'wikidata:' . $targetQid,
                        'name' => $info['label'],
                        'name_en' => $info['label_en'],
                        'type' => 'country',
                        'start_year' => $this->year($info['countryStart'] ?? null),
                        'confidence_level' => 'probable',
                        'status' => $publishTargets ? 1 : 0,
                    ]);
                }
                if ($publishTargets && !$polity->status) {
                    $polity->update(['status' => 1]);
                }
                $this->relate('event', $event->id, 'political_entity', $polity->id, 'involved_political_entity', $event, $sourceRefId);
                $stats['polities']++;
            }

            foreach ($data['locations'] as $targetQid => $info) {
                if (!$info['label']) {
                    $stats['skipped']++;
                    continue;
                }

                [$lat, $lng] = $this->point($info['coord']);
                $place = HistoricalPlace::where('external_id', 'wikidata:' . $targetQid)->first()
                    ?? HistoricalPlace::where('name', $info['label'])->first();

                if (!$place) {
                    $place = HistoricalPlace::create([
                        'external_id' => 'wikidata:' . $targetQid,
                        'name' => $info['label'],
                        'place_type' => 'other',
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'confidence_level' => 'probable',
                        'status' => $publishTargets ? 1 : 0,
                    ]);
                }

                if ($event->place_id === null) {
                    $event->update(['place_id' => $place->id]);
                }
                if ($event->latitude === null && $lat !== null) {
                    $event->update(['latitude' => $lat, 'longitude' => $lng]);
                }

                $this->relate('event', $event->id, 'place', $place->id, 'occurred_at', $event, $sourceRefId);
                $stats['places']++;
            }

            foreach ($data['partOf'] as $targetQid => $info) {
                if (!$info['label']) {
                    $stats['skipped']++;
                    continue;
                }

                $parent = HistoricalEvent::where('external_id', 'wikidata:' . $targetQid)->first();
                if (!$parent && ($parentYear = $this->year($info['start']))) {
                    $parent = HistoricalEvent::create([
                        'external_id' => 'wikidata:' . $targetQid,
                        'title' => $info['label'],
                        'event_type' => 'war',
                        'start_year' => $parentYear,
                        'year_precision' => 'year',
                        'importance' => 5,
                        'status' => $publishTargets ? 1 : 0,
                        'confidence_level' => 'probable',
                        'controversy_note' => 'Wikidata 冲突条目，尚未经过史学人工核验',
                    ]);
                }
                if (!$parent) {
                    $stats['skipped']++;
                    continue;
                }
                if ($publishTargets && !$parent->status) {
                    $parent->update(['status' => 1]);
                }

                $this->relate('event', $event->id, 'event', $parent->id, 'related_event', $event, $sourceRefId, '所属冲突：' . $info['label']);
                $stats['part_of']++;
            }
        }

        $this->table(array_keys($stats), [array_values($stats)]);
        $this->info('关系写入完成；已存在的关系会更新而不是重复插入。');

        return self::SUCCESS;
    }

    private function relate(
        string $sourceType,
        int $sourceId,
        string $targetType,
        int $targetId,
        string $relationType,
        HistoricalEvent $event,
        ?int $sourceRefId,
        ?string $note = null,
    ): void {
        DB::table('knowledge_relations')->updateOrInsert(
            [
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'relation_type' => $relationType,
            ],
            [
                'description' => $note,
                'start_year' => $event->start_year,
                'end_year' => $event->end_year,
                'time_precision' => 'year',
                'confidence_level' => 'probable',
                'source_reference_id' => $sourceRefId,
                'source_note' => 'Wikidata',
                'status' => 1,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    private function saveMap(int $eventId, string $qid, string $method, float $confidence): void
    {
        DB::table('external_entity_maps')->updateOrInsert(
            [
                'data_source_id' => DataSource::where('key', 'wikidata')->value('id'),
                'entity_type' => 'event',
                'external_id' => $qid,
            ],
            [
                'entity_id' => $eventId,
                'external_url' => 'https://www.wikidata.org/wiki/' . $qid,
                'match_method' => $method,
                'match_confidence' => $confidence,
                'is_primary' => $method === 'manual',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /**
     * 用中文标题/英文标题与 Wikidata 精确标签匹配，匹配结果唯一的才建立映射。
     *
     * @param  \Illuminate\Support\Collection<int, HistoricalEvent>  $events
     * @param  array<string, HistoricalEvent>  $eventByQid
     */
    private function linkByTitle(WikidataConnector $connector, $events, array &$eventByQid): void
    {
        $labelLang = [];
        foreach ($events as $event) {
            if (preg_match('/^wikidata:Q\d+$/', (string) $event->external_id)) {
                continue;
            }
            if ($event->title) {
                $labelLang[$event->title] = 'zh';
            }
            if ($event->title_en) {
                $labelLang[$event->title_en] = 'en';
            }
        }

        if (!$labelLang) {
            return;
        }

        $qidsByLabel = [];
        foreach (array_chunk(array_keys($labelLang), 30) as $labels) {
            $values = implode(' ', array_map(
                fn ($label) => '"' . $this->escape($label) . '"@' . $labelLang[$label],
                $labels
            ));

            $sparql = <<<SPARQL
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SELECT ?item ?label WHERE {
  VALUES ?label { {$values} }
  ?item rdfs:label ?label.
}
LIMIT 2000
SPARQL;

            foreach ($this->queryWithRetry($connector, $sparql) as $row) {
                $qid = $this->qid($row['item']['value'] ?? '');
                $label = $row['label']['value'] ?? null;
                if ($qid && $label) {
                    $qidsByLabel[$label][$qid] = true;
                }
            }
            usleep(300000);
        }

        $linked = 0;
        foreach ($events as $event) {
            $found = [];
            foreach (array_filter([$event->title, $event->title_en]) as $label) {
                foreach (array_keys($qidsByLabel[$label] ?? []) as $qid) {
                    $found[$qid] = true;
                }
            }

            if (count($found) !== 1) {
                continue;
            }

            $qid = array_key_first($found);
            if (isset($eventByQid[$qid])) {
                continue;
            }

            $eventByQid[$qid] = $event;
            $this->saveMap($event->id, $qid, 'title_match', 0.750);
            $linked++;
        }

        $this->line('按标题匹配到 ' . $linked . ' 个 Wikidata 条目（仅取唯一匹配）。');
    }

    private function queryWithRetry(WikidataConnector $connector, string $sparql): array
    {
        try {
            return $connector->query($sparql);
        } catch (\Throwable $e) {
            if (!str_contains($e->getMessage(), '429')) {
                throw $e;
            }
            sleep(8);

            return $connector->query($sparql);
        }
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    /** @param array<int, string> $qids */
    private function fetchRows(WikidataConnector $connector, array $qids): array
    {
        $sparql = $this->sparql($qids);
        $waits = [10, 20, 30];
        foreach ($waits as $i => $wait) {
            try {
                return $connector->query($sparql);
            } catch (\Throwable $e) {
                if (!str_contains($e->getMessage(), '429') || $i === count($waits) - 1) {
                    throw $e;
                }
                sleep($wait);
            }
        }

        return [];
    }

    /** @param array<int, string> $qids */
    private function sparql(array $qids): string
    {
        $values = implode(' ', array_map(fn ($q) => 'wd:' . $q, $qids));

        return <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SELECT ?item ?participant ?participantLabel ?participantLabelEn ?isHuman ?location ?locationLabel ?locationCoord ?country ?countryLabel ?countryLabelEn ?countryStart ?partOf ?partOfLabel ?partOfLabelEn ?partOfStart WHERE {
  VALUES ?item { {$values} }
  OPTIONAL {
    ?item wdt:P17 ?country.
    OPTIONAL { ?country rdfs:label ?countryLabel. FILTER(LANG(?countryLabel) = "zh") }
    OPTIONAL { ?country rdfs:label ?countryLabelEn. FILTER(LANG(?countryLabelEn) = "en") }
    OPTIONAL { ?country wdt:P571 ?countryStart. }
  }
  OPTIONAL {
    ?item wdt:P710 ?participant.
    OPTIONAL { ?participant rdfs:label ?participantLabel. FILTER(LANG(?participantLabel) = "zh") }
    OPTIONAL { ?participant rdfs:label ?participantLabelEn. FILTER(LANG(?participantLabelEn) = "en") }
    OPTIONAL { ?participant wdt:P31 wd:Q5. BIND(true AS ?isHuman) }
  }
  OPTIONAL {
    ?item wdt:P276 ?location.
    OPTIONAL { ?location rdfs:label ?locationLabel. FILTER(LANG(?locationLabel) = "zh") }
    OPTIONAL { ?location wdt:P625 ?locationCoord. }
  }
  OPTIONAL {
    ?item wdt:P361 ?partOf.
    OPTIONAL { ?partOf rdfs:label ?partOfLabel. FILTER(LANG(?partOfLabel) = "zh") }
    OPTIONAL { ?partOf rdfs:label ?partOfLabelEn. FILTER(LANG(?partOfLabelEn) = "en") }
    OPTIONAL { ?partOf wdt:P580 ?partOfStart. }
  }
}
LIMIT 20000
SPARQL;
    }

    private function qid(string $uri): ?string
    {
        return preg_match('#/entity/(Q\d+)$#', $uri, $m) ? $m[1] : null;
    }

    private function year(?string $iso): ?int
    {
        return ($iso && preg_match('/^(-?\d{1,4})[-\/]/', $iso, $m)) ? (int) $m[1] : null;
    }

    /** @return array{0: float|null, 1: float|null} */
    private function point(?string $wkt): array
    {
        if (!$wkt || !preg_match('/POINT\(\s*(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s*\)/i', $wkt, $m)) {
            return [null, null];
        }
        $lng = (float) $m[1];
        $lat = (float) $m[2];
        if (abs($lat) > 90 || abs($lng) > 180) {
            return [null, null];
        }

        return [$lat, $lng];
    }
}
