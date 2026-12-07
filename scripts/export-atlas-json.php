<?php

/**
 * 把 MySQL 数据库导出为项目内的 JSON 数据文件（atlas 数据集）。
 *
 * 设计目标：数据以 JSON 形式随项目版本管理，日常只需运行
 *   php artisan history:import --dataset=atlas
 * 即可重建数据，不再需要手工导入 SQL 文件。按世纪分文件，便于扩展到公元前/更远的年代。
 *
 * 用法：
 *   php scripts/export-atlas-json.php --database=history_dump_full_1207
 *   php scripts/export-atlas-json.php --database=myapp --output=database/data/atlas
 *
 * 选项：
 *   --database=  源数据库名（默认 myapp）
 *   --output=    输出目录（默认 database/data/atlas）
 *   --from=      起始年份（默认 -3000）
 *   --to=        结束年份（默认 2026）
 *   --span=      每个文件的年跨度（默认 100 年）
 *   --pretty=    0/1 是否格式化输出（默认 1）
 */

$defaults = [
    'database' => 'myapp',
    'output' => 'database/data/atlas',
    'from' => '-3000',
    'to' => '2026',
    'span' => '100',
    'pretty' => '1',
];

$options = $defaults;
foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--') || !str_contains($arg, '=')) {
        continue;
    }
    [$name, $value] = explode('=', substr($arg, 2), 2);
    if (array_key_exists($name, $options)) {
        $options[$name] = $value;
    }
}

$from = (int) $options['from'];
$to = (int) $options['to'];
$span = max(1, (int) $options['span']);
$pretty = $options['pretty'] !== '0';
$root = dirname(__DIR__);
$outputDir = str_starts_with($options['output'], '/')
    ? $options['output']
    : $root . '/' . $options['output'];

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    getenv('DB_HOST') ?: '127.0.0.1',
    getenv('DB_PORT') ?: '3306',
    $options['database']
);

try {
    $pdo = new PDO($dsn, getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: 'root', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, '数据库连接失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}

function rows(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll();
}

function writeJson(string $path, array $data, bool $pretty): void
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    if ($pretty) {
        $flags |= JSON_PRETTY_PRINT;
    }
    file_put_contents($path, json_encode($data, $flags) . PHP_EOL);
}

/** 按年份归入世纪文件名，负数年份（公元前）单独处理 */
function centuryFile(int $year, int $span): string
{
    if ($year < 0) {
        $start = -((int) (abs($year) / $span) + 1) * $span;
        $end = $start + $span - 1;
        return sprintf('BCE_%d_%d.json', abs($start), abs($end));
    }
    $start = (int) ($year / $span) * $span;
    return sprintf('%d_%d.json', $start, $start + $span - 1);
}

echo "→ 读取基础表…" . PHP_EOL;

$periods = rows($pdo, 'SELECT * FROM historical_periods ORDER BY sort_order, id');
$regions = rows($pdo, 'SELECT * FROM regions ORDER BY sort_order, id');
$sources = rows($pdo, 'SELECT * FROM source_references ORDER BY id');
$entities = rows($pdo, 'SELECT * FROM political_entities ORDER BY id');
$places = rows($pdo, 'SELECT * FROM historical_places ORDER BY id');
$people = rows($pdo, 'SELECT * FROM historical_people ORDER BY id');
$works = rows($pdo, 'SELECT * FROM historical_works ORDER BY id');
$events = rows($pdo, 'SELECT * FROM historical_events ORDER BY start_year, id');
$relations = rows($pdo, 'SELECT * FROM knowledge_relations ORDER BY id');

/** 稳定合成键：无 external_id 的旧记录也能幂等导入 */
function stableKey(string $type, array $row): string
{
    if (!empty($row['external_id'])) {
        return $row['external_id'];
    }
    $seed = $row['name'] ?? $row['title'] ?? '';
    $year = $row['start_year'] ?? $row['birth_year'] ?? $row['created_year'] ?? $row['publish_year'] ?? '';
    return 'auto:' . $type . ':' . md5($seed . '|' . $year);
}

/** id => external_id 映射 */
function keyMap(array $rows, string $type): array
{
    $map = [];
    foreach ($rows as $row) {
        $map[(int) $row['id']] = stableKey($type, $row);
    }
    return $map;
}

$periodKeys = keyMap($periods, 'period');
$regionKeys = keyMap($regions, 'region');
$sourceKeys = keyMap($sources, 'source');
$entityKeys = keyMap($entities, 'entity');
$placeKeys = keyMap($places, 'place');
$peopleKeys = keyMap($people, 'person');

/** 著作的稳定键：优先用 external_entity_maps 的 QID，无映射则用 标题|年份 */
$workKeys = [];
foreach (rows($pdo, "SELECT entity_id, external_id FROM external_entity_maps WHERE entity_type='work' AND is_primary=1") as $map) {
    $workKeys[(int) $map['entity_id']] = 'wikidata:' . $map['external_id'];
}

/** entity_sources: entity_type + entity_id => [source keys] */
$entitySources = [];
foreach (rows($pdo, 'SELECT entity_type, entity_id, source_reference_id FROM entity_sources ORDER BY id') as $row) {
    $key = $sourceKeys[(int) $row['source_reference_id']] ?? null;
    if ($key) {
        $entitySources[$row['entity_type']][(int) $row['entity_id']][] = $key;
    }
}

/** event_people: event_id => [{person:key, role, importance}] */
$eventPeople = [];
foreach (rows($pdo, 'SELECT event_id, person_id, role, importance FROM event_people ORDER BY id') as $row) {
    $key = $peopleKeys[(int) $row['person_id']] ?? null;
    if ($key) {
        $eventPeople[(int) $row['event_id']][] = [
            'person' => $key,
            'role' => $row['role'],
            'importance' => (int) $row['importance'],
        ];
    }
}

/** event_regions: event_id => [region keys] */
$eventRegions = [];
foreach (rows($pdo, 'SELECT event_id, region_id FROM event_regions ORDER BY id') as $row) {
    $key = $regionKeys[(int) $row['region_id']] ?? null;
    if ($key) {
        $eventRegions[(int) $row['event_id']][] = $key;
    }
}

function ref(?array $map, $id): ?string
{
    if ($id === null) {
        return null;
    }
    return $map[(int) $id] ?? null;
}

echo '→ 导出 ' . count($events) . ' 个事件、' . count($people) . ' 个人物、' . count($works) . ' 部著作…' . PHP_EOL;

if (is_dir($outputDir)) {
    foreach (glob($outputDir . '/*.json') as $file) {
        unlink($file);
    }
} else {
    mkdir($outputDir, 0755, true);
}

// ---------- common.json：全局共享字典 ----------
$common = [
    '_meta' => [
        'dataset' => 'atlas',
        'part' => 'common',
        'source_database' => $options['database'],
        'generated_at' => date('c'),
        'note' => '跨世纪共享字典。key 为稳定去重键（external_id）。',
    ],
    'periods' => [],
    'regions' => [],
    'sources' => [],
    'entities' => [],
    'places' => [],
    'people' => [],
    'works' => [],
];
foreach ($periods as $row) {
    $common['periods'][] = array_filter([
        'key' => stableKey('period', $row),
        'name' => $row['name'],
        'name_en' => $row['name_en'] ?? null,
        'start_year' => (int) $row['start_year'],
        'end_year' => $row['end_year'] === null ? null : (int) $row['end_year'],
        'description' => $row['description'] ?? null,
        'sort_order' => (int) ($row['sort_order'] ?? 0),
    ], fn ($v) => $v !== null);
}
foreach ($regions as $row) {
    $common['regions'][] = array_filter([
        'key' => stableKey('region', $row),
        'name' => $row['name'],
        'name_en' => $row['name_en'] ?? null,
        'description' => $row['description'] ?? null,
        'lat' => $row['latitude'] ?? null,
        'lng' => $row['longitude'] ?? null,
        'sort_order' => (int) ($row['sort_order'] ?? 0),
    ], fn ($v) => $v !== null);
}
foreach ($sources as $row) {
    $common['sources'][] = array_filter([
        'key' => stableKey('source', $row),
        'title' => $row['title'],
        'author' => $row['author'] ?? null,
        'publisher' => $row['publisher'] ?? null,
        'publish_year' => $row['publish_year'] ?? null,
        'source_type' => $row['source_type'] ?? 'website',
        'url' => $row['url'] ?? null,
        'access_notes' => $row['access_notes'] ?? null,
    ], fn ($v) => $v !== null);
}
// ---------- 世纪文件：每个文件只包含该世纪的事件与关系 ----------
$buckets = [];

foreach ($events as $row) {
    $year = (int) $row['start_year'];
    if ($year < $from || $year > $to) {
        continue;
    }
    $id = (int) $row['id'];
    $file = centuryFile($year, $span);
    $buckets[$file]['events'][] = array_filter([
        'key' => stableKey('event', $row),
        'title' => $row['title'],
        'title_en' => $row['title_en'] ?? null,
        'type' => $row['event_type'] ?? null,
        'period' => ref($periodKeys, $row['period_id']),
        'entity' => ref($entityKeys, $row['political_entity_id']),
        'place' => ref($placeKeys, $row['place_id']),
        'start_year' => (int) $row['start_year'],
        'start_month' => $row['start_month'] ?? null,
        'start_day' => $row['start_day'] ?? null,
        'end_year' => $row['end_year'] === null ? null : (int) $row['end_year'],
        'end_month' => $row['end_month'] ?? null,
        'end_day' => $row['end_day'] ?? null,
        'precision' => $row['year_precision'] ?? 'year',
        'date_controversy' => $row['date_controversy'] ?? null,
        'confidence_level' => $row['confidence_level'] ?? 'verified',
        'controversy' => $row['controversy_note'] ?? null,
        'location_name' => $row['location_name'] ?? null,
        'lat' => $row['latitude'] ?? null,
        'lng' => $row['longitude'] ?? null,
        'representative_location' => (bool) ($row['is_representative_location'] ?? false),
        'summary' => $row['summary'] ?? null,
        'detail' => $row['detail'] ?? null,
        'background' => $row['background'] ?? null,
        'consequence' => $row['consequence'] ?? null,
        'importance' => (int) ($row['importance'] ?? 3),
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'status' => (int) ($row['status'] ?? 1),
        'regions' => $eventRegions[$id] ?? [],
        'people' => $eventPeople[$id] ?? [],
        'sources' => $entitySources['event'][$id] ?? [],
    ], fn ($v) => $v !== null);
}

foreach ($entities as $row) {
    $id = (int) $row['id'];
    $common['entities'][] = array_filter([
        'key' => stableKey('entity', $row),
        'name' => $row['name'],
        'name_en' => $row['name_en'] ?? null,
        'type' => $row['type'] ?? null,
        'capital' => $row['capital'] ?? null,
        'region' => ref($regionKeys, $row['region_id']),
        'start_year' => $row['start_year'] === null ? null : (int) $row['start_year'],
        'end_year' => $row['end_year'] === null ? null : (int) $row['end_year'],
        'description' => $row['description'] ?? null,
        'confidence_level' => $row['confidence_level'] ?? 'verified',
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'status' => (int) ($row['status'] ?? 1),
        'predecessor' => ref($entityKeys, $row['predecessor_id']),
        'successor' => ref($entityKeys, $row['successor_id']),
        'sources' => $entitySources['political_entity'][$id] ?? [],
    ], fn ($v) => $v !== null);
}

foreach ($places as $row) {
    $id = (int) $row['id'];
    $common['places'][] = array_filter([
        'key' => stableKey('place', $row),
        'name' => $row['name'],
        'name_en' => $row['name_en'] ?? null,
        'place_type' => $row['place_type'] ?? 'city',
        'region' => ref($regionKeys, $row['region_id']),
        'entity' => ref($entityKeys, $row['political_entity_id']),
        'lat' => $row['latitude'] ?? null,
        'lng' => $row['longitude'] ?? null,
        'modern_location' => $row['modern_location'] ?? null,
        'historical_region' => $row['historical_region'] ?? null,
        'start_year' => $row['start_year'] === null ? null : (int) $row['start_year'],
        'end_year' => $row['end_year'] === null ? null : (int) $row['end_year'],
        'time_precision' => $row['time_precision'] ?? 'approximate',
        'confidence_level' => $row['confidence_level'] ?? 'verified',
        'significance' => $row['historical_significance'] ?? null,
        'description' => $row['description'] ?? null,
        'status' => (int) ($row['status'] ?? 1),
        'sources' => [],
    ], fn ($v) => $v !== null);
}

foreach ($people as $row) {
    $id = (int) $row['id'];
    $common['people'][] = array_filter([
        'key' => stableKey('person', $row),
        'name' => $row['name'],
        'name_en' => $row['name_en'] ?? null,
        'original_name' => $row['original_name'] ?? null,
        'gender' => $row['gender'] ?? null,
        'entity' => ref($entityKeys, $row['political_entity_id']),
        'birth_year' => $row['birth_year'] === null ? null : (int) $row['birth_year'],
        'death_year' => $row['death_year'] === null ? null : (int) $row['death_year'],
        'birth_year_precision' => $row['birth_year_precision'] ?? 'exact',
        'death_year_precision' => $row['death_year_precision'] ?? 'exact',
        'birth_place' => $row['birth_place'] ?? null,
        'birth_lat' => $row['birth_latitude'] ?? null,
        'birth_lng' => $row['birth_longitude'] ?? null,
        'birth_place_key' => ref($placeKeys, $row['birth_place_id']),
        'activity_locations' => $row['activity_locations'] ?? null,
        'occupation' => $row['occupation'] ?? null,
        'category' => $row['category'] ?? null,
        'summary' => $row['summary'] ?? null,
        'biography' => $row['biography'] ?? null,
        'importance' => (int) ($row['importance'] ?? 3),
        'confidence_level' => $row['confidence_level'] ?? 'verified',
        'status' => (int) ($row['status'] ?? 1),
        'sources' => $entitySources['person'][$id] ?? [],
    ], fn ($v) => $v !== null);
}

foreach ($works as $row) {
    $id = (int) $row['id'];
    $key = $workKeys[$id] ?? ('work:' . md5($row['title'] . '|' . ($row['created_year'] ?? '')));
    $common['works'][] = array_filter([
        'key' => $key,
        'title' => $row['title'],
        'title_en' => $row['title_en'] ?? null,
        'original_title' => $row['original_title'] ?? null,
        'work_type' => $row['work_type'] ?? 'book',
        'period' => ref($periodKeys, $row['period_id']),
        'created_year' => $row['created_year'] === null ? null : (int) $row['created_year'],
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
        'sources' => $entitySources['work'][$id] ?? [],
    ], fn ($v) => $v !== null);
}

writeJson($outputDir . '/common.json', $common, $pretty);

foreach ($relations as $row) {
    $fromType = $row['source_type'];
    $toType = $row['target_type'];
    $fromMap = match ($fromType) {
        'event' => $events, 'person' => $people, 'place' => $places,
        'political_entity' => $entities, 'work' => $works, default => [],
    };
    $toMap = match ($toType) {
        'event' => $events, 'person' => $people, 'place' => $places,
        'political_entity' => $entities, 'work' => $works, default => [],
    };
    $fromRow = null;
    $toRow = null;
    foreach ($fromMap as $candidate) {
        if ((int) $candidate['id'] === (int) $row['source_id']) { $fromRow = $candidate; break; }
    }
    foreach ($toMap as $candidate) {
        if ((int) $candidate['id'] === (int) $row['target_id']) { $toRow = $candidate; break; }
    }
    if (!$fromRow || !$toRow) {
        continue;
    }
    $typeKey = match ($fromType) {
        'event' => 'event', 'person' => 'person', 'place' => 'place',
        'political_entity' => 'entity', 'work' => 'work', default => 'entity',
    };
    $fromKey = $fromType === 'work'
        ? ($workKeys[(int) $fromRow['id']] ?? null)
        : stableKey($typeKey, $fromRow);
    $toTypeKey = match ($toType) {
        'event' => 'event', 'person' => 'person', 'place' => 'place',
        'political_entity' => 'entity', 'work' => 'work', default => 'entity',
    };
    $toKey = $toType === 'work'
        ? ($workKeys[(int) $toRow['id']] ?? null)
        : stableKey($toTypeKey, $toRow);
    if (!$fromKey || !$toKey) {
        continue;
    }
    $year = (int) ($fromRow['start_year'] ?? $fromRow['birth_year'] ?? $fromRow['created_year'] ?? 0);
    if ($year < $from || $year > $to) {
        continue;
    }
    $file = centuryFile($year, $span);
    $buckets[$file]['relations'][] = array_filter([
        'from' => $fromType . ':' . $fromKey,
        'to' => $toType . ':' . $toKey,
        'type' => $row['relation_type'],
        'description' => $row['description'] ?? null,
        'start_year' => $row['start_year'] ?? null,
        'end_year' => $row['end_year'] ?? null,
        'confidence' => $row['confidence_level'] ?? 'probable',
        'source_note' => $row['source_note'] ?? null,
        'status' => (int) ($row['status'] ?? 1),
    ], fn ($v) => $v !== null);
}

ksort($buckets);
$manifest = [
    'dataset' => 'atlas',
    'version' => '1.0',
    'source_database' => $options['database'],
    'generated_at' => date('c'),
    'range' => [$from, $to],
    'span' => $span,
    'files' => [],
];

foreach ($buckets as $file => $payload) {
    $payload = ['_meta' => [
        'dataset' => 'atlas',
        'file' => $file,
        'counts' => [
            'events' => count($payload['events'] ?? []),
            'relations' => count($payload['relations'] ?? []),
        ],
    ]] + $payload;
    writeJson($outputDir . '/' . $file, $payload, $pretty);
    $manifest['files'][] = $file;
    printf("  ✓ %-20s 事件 %4d / 关系 %3d\n", $file, $payload['_meta']['counts']['events'], $payload['_meta']['counts']['relations']);
}

writeJson($outputDir . '/_manifest.json', $manifest, $pretty);
echo '→ 完成，输出目录：' . $outputDir . PHP_EOL;
