<?php

/**
 * 从 raw_records 中提取 Wikidata 中文标签，生成回填映射表。
 *
 * 背景：atlas 数据集里的事件/人物/著作/政权标题直接用了 Wikidata 英文标签，
 * 导致前端大量展示英文。这里把采集时保留下来的中文 itemLabel 提取出来，
 * 供 history:zh-labels 命令回填主标题。
 *
 * 用法：
 *   php scripts/extract-zh-labels.php [--database=myapp] [--output=database/data/labels/zh_labels.json]
 *
 * 选项：
 *   --database=  源数据库（默认读 .env 的 DB_DATABASE）
 *   --output=    输出 JSON 路径
 *   --report=1   打印覆盖率报告（默认 1）
 */

$root = dirname(__DIR__);

// 解析 .env
$env = [];
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim(trim($v), "\"'");
    }
}

$options = [
    'database' => $env['DB_DATABASE'] ?? 'myapp',
    'output' => 'database/data/labels/zh_labels.json',
    'report' => '1',
];
foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--') || !str_contains($arg, '=')) {
        continue;
    }
    [$name, $value] = explode('=', substr($arg, 2), 2);
    if (array_key_exists($name, $options)) {
        $options[$name] = $value;
    }
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $env['DB_HOST'] ?? '127.0.0.1',
    $env['DB_PORT'] ?? '3306',
    $options['database']
);

try {
    $pdo = new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：{$e->getMessage()}\n");
    exit(1);
}

// 类型映射：raw_records.normalized_entity_type -> 输出分组
$groupMap = [
    'event' => 'events',
    'events' => 'events',
    'person' => 'people',
    'people' => 'people',
    'work' => 'works',
    'works' => 'works',
    'entity' => 'entities',
    'political_entity' => 'entities',
    'entities' => 'entities',
    'place' => 'places',
    'places' => 'places',
];

$hasCjk = static fn(string $s): bool => (bool) preg_match('/[\x{4e00}-\x{9fff}]/u', $s);

$out = [];
$langCounter = [];
$typeCounter = [];
$duplicates = 0;

$stmt = $pdo->query('SELECT external_id, record_type, normalized_entity_type, payload FROM raw_records');
while ($row = $stmt->fetch()) {
    $rawType = strtolower((string) ($row['normalized_entity_type'] ?: $row['record_type']));
    $typeCounter[$rawType] = ($typeCounter[$rawType] ?? 0) + 1;

    $payload = json_decode((string) $row['payload'], true);
    if (!is_array($payload)) {
        continue;
    }

    $label = $payload['itemLabel'] ?? null;
    if (!is_array($label) || !isset($label['value'])) {
        continue;
    }
    $lang = (string) ($label['xml:lang'] ?? 'none');
    $langCounter[$lang] = ($langCounter[$lang] ?? 0) + 1;

    $zh = $label['value'];
    if (!$hasCjk($zh)) {
        continue;
    }

    $group = $groupMap[$rawType] ?? null;
    if ($group === null) {
        continue;
    }

    $qid = (string) $row['external_id'];
    $en = $payload['itemLabelEn']['value'] ?? null;

    if (isset($out[$group][$qid])) {
        $duplicates++;
        // 已存在则保留先出现的（原始采集顺序），不覆盖
        continue;
    }

    $out[$group][$qid] = [
        'zh' => $zh,
        'en' => is_string($en) ? $en : null,
        'lang' => $lang,
    ];
}

ksort($out);
foreach ($out as $g => $items) {
    ksort($items);
    $out[$g] = $items;
}

$outPath = str_starts_with($options['output'], '/')
    ? $options['output']
    : $root . '/' . $options['output'];
if (!is_dir(dirname($outPath))) {
    mkdir(dirname($outPath), 0755, true);
}
file_put_contents($outPath, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

if ($options['report'] === '1') {
    echo "中文标签映射已生成：{$outPath}\n\n";
    echo "raw_records 类型分布：\n";
    foreach ($typeCounter as $t => $n) {
        echo "  {$t}: {$n}\n";
    }
    echo "\nitemLabel 语种分布：\n";
    foreach ($langCounter as $l => $n) {
        echo "  {$l}: {$n}\n";
    }
    echo "\n提取到中文标签：\n";
    $total = 0;
    foreach ($out as $g => $items) {
        echo "  {$g}: " . count($items) . "\n";
        $total += count($items);
    }
    echo "  合计: {$total}（跳过重复 {$duplicates} 条）\n";
}
