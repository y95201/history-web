<?php

namespace App\Services\DataSources;

use Illuminate\Support\Facades\Http;

/**
 * Wikidata SPARQL 连接器。
 *
 * 只负责取数和原始响应，不直接写正式历史实体。
 * 所有写库动作由 WikidataImporter 完成，便于先落原始层。
 *
 * 端点策略：
 *  - 默认按「官方端点 → QLever Wikidata 镜像」顺序尝试，适国内等无法直连
 *    query.wikidata.org 的环境；
 *  - 可用 WIKIDATA_SPARQL_ENDPOINT 指定单一端点（如自建代理/镜像）；
 *  - 查询语句使用各端点都支持的写法（显式 PREFIX + rdfs:label），
 *    不依赖 WDQS 专有的 wikibase:label 服务。
 */
class WikidataConnector
{
    public const OFFICIAL = 'https://query.wikidata.org/sparql';

    /** QLever 托管的 Wikidata 全量索引，查询语法与 WDQS 基本兼容 */
    public const QLEVER = 'https://qlever.dev/api/wikidata';

    private ?string $resolved = null;

    public function __construct(private readonly int $timeout = 60)
    {
    }

    /** 当前实际使用的端点（取数成功后才有值） */
    public function endpoint(): ?string
    {
        return $this->resolved;
    }

    /**
     * 候选端点顺序：显式配置优先，否则官方 + QLever 回退。
     *
     * @return string[]
     */
    public function endpoints(): array
    {
        $configured = config('services.wikidata.endpoint');
        if (is_string($configured) && $configured !== '') {
            return [$configured];
        }

        return [self::OFFICIAL, self::QLEVER];
    }

    public function isReachable(): bool
    {
        try {
            $this->query($this->probeQuery());

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 执行 SPARQL 并返回 bindings 数组。
     *
     * @return array<int, array<string, array{value: string, type?: string}>>
     */
    public function query(string $sparql): array
    {
        $errors = [];
        foreach ($this->candidates() as $endpoint) {
            try {
                $bindings = $this->request($endpoint, $sparql);
                $this->resolved = $endpoint;

                return $bindings;
            } catch (\Throwable $e) {
                $errors[] = $endpoint . ' => ' . $e->getMessage();
            }
        }

        throw new \RuntimeException('所有 Wikidata SPARQL 端点均不可用：' . implode('；', $errors));
    }

    /**
     * 预置查询：语句同时兼容 WDQS 与 QLever。
     *
     * 年份型数据集（people/polities/works/events）按 $year 过滤，便于 1800—2026 逐年分批；
     * places 不带年份，用 $offset 分页。
     */
    public function preset(string $preset, int $limit = 20, ?int $year = null, int $offset = 0): string
    {
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $tail = $offset > 0 ? "ORDER BY ?item\nLIMIT {$limit} OFFSET {$offset}" : "ORDER BY ?item\nLIMIT {$limit}";
        $year = $year ?? 1900;

        return match ($preset) {
            'people' => <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?itemDescriptionEn ?dob ?dod ?birthPlace ?birthPlaceLabel ?country ?countryLabel WHERE {
  ?item wdt:P31 wd:Q5;
        wdt:P569 ?dob;
        wdt:P570 ?dod;
        wdt:P27 ?country.
  FILTER(YEAR(?dob) = {$year})
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
  OPTIONAL { ?item schema:description ?itemDescriptionEn. FILTER(LANG(?itemDescriptionEn) = "en") }
  OPTIONAL { ?item wdt:P19 ?birthPlace. OPTIONAL { ?birthPlace rdfs:label ?birthPlaceLabel. FILTER(LANG(?birthPlaceLabel) = "zh") } }
  OPTIONAL { ?country rdfs:label ?countryLabel. FILTER(LANG(?countryLabel) = "zh") }
}
{$tail}
SPARQL,
            'polities' => <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?inception ?dissolved ?capital ?capitalLabel WHERE {
  ?item wdt:P31/wdt:P279* wd:Q7275; wdt:P571 ?inception.
  FILTER(YEAR(?inception) = {$year})
  OPTIONAL { ?item wdt:P576 ?dissolved. }
  OPTIONAL { ?item wdt:P36 ?capital. OPTIONAL { ?capital rdfs:label ?capitalLabel. FILTER(LANG(?capitalLabel) = "zh") } }
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
}
{$tail}
SPARQL,
            'works' => <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?pub ?creator ?creatorLabel WHERE {
  ?item wdt:P31 wd:Q571; wdt:P577 ?pub.
  FILTER(YEAR(?pub) = {$year})
  OPTIONAL { ?item wdt:P50 ?creator. OPTIONAL { ?creator rdfs:label ?creatorLabel. FILTER(LANG(?creatorLabel) = "zh") } }
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
}
{$tail}
SPARQL,
            'events' => <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?start ?end ?coord ?location ?locationLabel ?locationCoord WHERE {
  ?item wdt:P31/wdt:P279* wd:Q178561; wdt:P580 ?start.
  FILTER(YEAR(?start) = {$year})
  OPTIONAL { ?item wdt:P582 ?end. }
  OPTIONAL { ?item wdt:P625 ?coord. }
  OPTIONAL { ?item wdt:P276 ?location. OPTIONAL { ?location rdfs:label ?locationLabel. FILTER(LANG(?locationLabel) = "zh") } OPTIONAL { ?location wdt:P625 ?locationCoord. } }
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
}
{$tail}
SPARQL,
            'revolutions' => $this->eventPreset('Q10931', $year, $tail),
            'coups' => $this->eventPreset('Q2998921', $year, $tail),
            'treaties' => $this->eventPreset('Q131569', $year, $tail),
            'disasters' => $this->eventPreset('Q3839081', $year, $tail),
            'places' => <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?country ?countryLabel ?coord WHERE {
  ?item wdt:P31/wdt:P279* wd:Q515; wdt:P17 ?country; wdt:P625 ?coord.
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
  OPTIONAL { ?country rdfs:label ?countryLabel. FILTER(LANG(?countryLabel) = "zh") }
}
{$tail}
SPARQL,
            default => throw new \InvalidArgumentException('未知 Wikidata 预设：' . $preset),
        };
    }

    /**
     * 通用“事件类”查询：革命、政变、条约、灾害等共用同一套字段。
     * 时间取开始时间(P580)或时间点(P585)，两者都缺的条目不会返回。
     */
    private function eventPreset(string $class, int $year, string $tail): string
    {
        return <<<SPARQL
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX schema: <http://schema.org/>
SELECT ?item ?itemLabel ?itemLabelEn ?itemDescription ?start ?end ?coord ?location ?locationLabel ?locationCoord WHERE {
  ?item wdt:P31/wdt:P279* wd:{$class}.
  { ?item wdt:P580 ?start. } UNION { ?item wdt:P585 ?start. }
  FILTER(YEAR(?start) = {$year})
  OPTIONAL { ?item wdt:P582 ?end. }
  OPTIONAL { ?item wdt:P625 ?coord. }
  OPTIONAL { ?item wdt:P276 ?location. OPTIONAL { ?location rdfs:label ?locationLabel. FILTER(LANG(?locationLabel) = "zh") } OPTIONAL { ?location wdt:P625 ?locationCoord. } }
  OPTIONAL { ?item rdfs:label ?itemLabel. FILTER(LANG(?itemLabel) = "zh") }
  OPTIONAL { ?item rdfs:label ?itemLabelEn. FILTER(LANG(?itemLabelEn) = "en") }
  OPTIONAL { ?item schema:description ?itemDescription. FILTER(LANG(?itemDescription) = "zh") }
}
{$tail}
SPARQL;
    }

    /**
     * 端点顺序：已解析成功的端点优先，其余作为回退。
     *
     * @return string[]
     */
    private function candidates(): array
    {
        $endpoints = $this->endpoints();
        if ($this->resolved && in_array($this->resolved, $endpoints, true)) {
            return array_values(array_unique([$this->resolved, ...$endpoints]));
        }

        return $endpoints;
    }

    /**
     * @return array<int, array<string, array{value: string, type?: string}>>
     */
    private function request(string $endpoint, string $sparql): array
    {
        $response = Http::timeout($this->timeout)->withHeaders([
            'Accept' => 'application/sparql-results+json',
            'User-Agent' => $this->userAgent(),
        ])->get($endpoint, [
            'query' => $sparql,
            'format' => 'json',
        ]);

        if (!$response->successful()) {
            $detail = $response->json('exception') ?? $response->json('message') ?? '';

            throw new \RuntimeException(
                'SPARQL 请求失败：HTTP ' . $response->status() . ($detail ? '（' . $detail . '）' : '')
            );
        }

        $bindings = $response->json('results.bindings');

        if (!is_array($bindings)) {
            throw new \RuntimeException('返回结构异常：缺少 results.bindings');
        }

        return $bindings;
    }

    private function probeQuery(): string
    {
        return <<<'SPARQL'
PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
SELECT ?item WHERE { ?item wdt:P31 wd:Q5 } LIMIT 1
SPARQL;
    }

    private function userAgent(): string
    {
        return 'HistoryAtlasBot/1.0 (history-atlas research; contact: admin@history-atlas.local)';
    }
}
