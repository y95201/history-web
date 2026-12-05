<?php

namespace App\Services\DataSources;

use App\Models\Data\DataSource;
use App\Models\Data\ExternalEntityMap;
use App\Models\Data\ImportRun;
use App\Models\Data\RawRecord;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPeriod;
use App\Models\History\SourceReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * GDELT 日度事件文件导入器。
 *
 * 重要边界：
 *  - GDELT 是新闻编码数据，不是史学核验后的事件；
 *  - 原始行全部落 raw_records；
 *  - 归并后的事件一律 status=0（不公开）、confidence=uncertain；
 *  - 同一事件被多家媒体报道不会被导入为多个历史事件，而是聚为一个 cluster。
 */
class GdeltImporter
{
    public const COLUMNS = [
        'GlobalEventID', 'Day', 'MonthYear', 'Year', 'FractionDate',
        'Actor1Code', 'Actor1Name', 'Actor1CountryCode', 'Actor1KnownGroupCode', 'Actor1EthnicCode',
        'Actor1Religion1Code', 'Actor1Religion2Code', 'Actor1Type1Code', 'Actor1Type2Code', 'Actor1Type3Code',
        'Actor2Code', 'Actor2Name', 'Actor2CountryCode', 'Actor2KnownGroupCode', 'Actor2EthnicCode',
        'Actor2Religion1Code', 'Actor2Religion2Code', 'Actor2Type1Code', 'Actor2Type2Code', 'Actor2Type3Code',
        'IsRootEvent', 'EventCode', 'EventBaseCode', 'EventRootCode', 'QuadClass',
        'GoldsteinScale', 'NumMentions', 'NumSources', 'NumArticles', 'AvgTone',
        'Actor1Geo_Type', 'Actor1Geo_Fullname', 'Actor1Geo_CountryCode', 'Actor1Geo_ADM1Code', 'Actor1Geo_ADM2Code',
        'Actor1Geo_Lat', 'Actor1Geo_Long', 'Actor1Geo_FeatureID',
        'Actor2Geo_Type', 'Actor2Geo_Fullname', 'Actor2Geo_CountryCode', 'Actor2Geo_ADM1Code', 'Actor2Geo_ADM2Code',
        'Actor2Geo_Lat', 'Actor2Geo_Long', 'Actor2Geo_FeatureID',
        'ActionGeo_Type', 'ActionGeo_Fullname', 'ActionGeo_CountryCode', 'ActionGeo_ADM1Code', 'ActionGeo_ADM2Code',
        'ActionGeo_Lat', 'ActionGeo_Long', 'ActionGeo_FeatureID',
        'DATEADDED', 'SOURCEURL',
    ];

    /** 58 列旧版事件文件（无 ADM2 字段） */
    public const COLUMNS_58 = [
        'GlobalEventID', 'Day', 'MonthYear', 'Year', 'FractionDate',
        'Actor1Code', 'Actor1Name', 'Actor1CountryCode', 'Actor1KnownGroupCode', 'Actor1EthnicCode',
        'Actor1Religion1Code', 'Actor1Religion2Code', 'Actor1Type1Code', 'Actor1Type2Code', 'Actor1Type3Code',
        'Actor2Code', 'Actor2Name', 'Actor2CountryCode', 'Actor2KnownGroupCode', 'Actor2EthnicCode',
        'Actor2Religion1Code', 'Actor2Religion2Code', 'Actor2Type1Code', 'Actor2Type2Code', 'Actor2Type3Code',
        'IsRootEvent', 'EventCode', 'EventBaseCode', 'EventRootCode', 'QuadClass',
        'GoldsteinScale', 'NumMentions', 'NumSources', 'NumArticles', 'AvgTone',
        'Actor1Geo_Type', 'Actor1Geo_Fullname', 'Actor1Geo_CountryCode', 'Actor1Geo_ADM1Code',
        'Actor1Geo_Lat', 'Actor1Geo_Long', 'Actor1Geo_FeatureID',
        'Actor2Geo_Type', 'Actor2Geo_Fullname', 'Actor2Geo_CountryCode', 'Actor2Geo_ADM1Code',
        'Actor2Geo_Lat', 'Actor2Geo_Long', 'Actor2Geo_FeatureID',
        'ActionGeo_Type', 'ActionGeo_Fullname', 'ActionGeo_CountryCode', 'ActionGeo_ADM1Code',
        'ActionGeo_Lat', 'ActionGeo_Long', 'ActionGeo_FeatureID',
        'DATEADDED', 'SOURCEURL',
    ];
    public const ROOT_LABELS = [
        '01' => '公开声明', '02' => '呼吁', '03' => '表达合作意愿', '04' => '磋商',
        '05' => '外交合作', '06' => '物质合作', '07' => '提供援助', '08' => '让步',
        '09' => '调查', '10' => '要求', '11' => '不满', '12' => '拒绝',
        '13' => '威胁', '14' => '抗议', '15' => '展示武力', '16' => '降低关系',
        '17' => '胁迫', '18' => '攻击', '19' => '战斗', '20' => '大规模暴力',
    ];

    /** FIPS 10-4 国家代码 → 区域键 */
    public const COUNTRY_REGIONS = [
        'US' => 'north_america', 'CA' => 'north_america', 'MX' => 'central_america',
        'BR' => 'south_america', 'AR' => 'south_america', 'CL' => 'south_america', 'PE' => 'south_america',
        'UK' => 'europe', 'FR' => 'europe', 'GM' => 'europe', 'IT' => 'europe', 'SP' => 'europe',
        'PL' => 'eastern_europe', 'RS' => 'eastern_europe', 'UP' => 'eastern_europe', 'BO' => 'eastern_europe',
        'CH' => 'east_asia', 'JA' => 'east_asia', 'KN' => 'east_asia', 'KS' => 'east_asia', 'TW' => 'east_asia',
        'IN' => 'south_asia', 'PK' => 'south_asia', 'BG' => 'south_asia', 'CE' => 'south_asia', 'NP' => 'south_asia',
        'IR' => 'west_asia', 'IZ' => 'west_asia', 'SY' => 'west_asia', 'IS' => 'west_asia', 'TU' => 'west_asia',
        'SA' => 'west_asia', 'KU' => 'west_asia', 'QA' => 'west_asia', 'AE' => 'west_asia', 'YM' => 'west_asia',
        'EG' => 'north_africa', 'LY' => 'north_africa', 'TS' => 'north_africa', 'MO' => 'north_africa', 'AG' => 'north_africa',
        'NI' => 'west_africa', 'GH' => 'west_africa', 'SG' => 'west_africa', 'CM' => 'west_africa',
        'KE' => 'east_africa', 'ET' => 'east_africa', 'SO' => 'east_africa', 'SU' => 'east_africa', 'TZ' => 'east_africa',
        'CG' => 'central_africa', 'CF' => 'central_africa', 'AO' => 'southern_africa', 'SF' => 'southern_africa',
        'ZM' => 'southern_africa', 'ZW' => 'southern_africa', 'MZ' => 'southern_africa',
        'ID' => 'southeast_asia', 'RP' => 'southeast_asia', 'VM' => 'southeast_asia', 'TH' => 'southeast_asia',
        'BM' => 'southeast_asia', 'MY' => 'southeast_asia', 'SN' => 'southeast_asia',
        'AS' => 'oceania', 'NZ' => 'oceania', 'PP' => 'oceania', 'FJ' => 'oceania',
    ];

    public function run(DataSource $source, ImportRun $run, string $date, int $limit, int $maxClusters = 25): array
    {
        $stats = [
            'raw_fetched' => 0, 'raw_stored' => 0, 'parsed' => 0,
            'clusters' => 0, 'events_created' => 0, 'events_updated' => 0,
            'skipped' => 0, 'failed' => 0, 'zip_bytes' => 0,
        ];

        [$rows, $zipBytes] = $this->downloadAndParse($date, $limit);
        $stats['raw_fetched'] = count($rows);
        $stats['parsed'] = count($rows);
        $stats['zip_bytes'] = $zipBytes;

        $stats['raw_stored'] = $this->storeRaw($source, $rows);

        $clusters = $this->cluster($rows, max(1, min($maxClusters, 200)));
        $stats['clusters'] = count($clusters);

        $sourceRef = SourceReference::updateOrCreate(
            ['external_id' => 'gdelt:export:' . $date],
            [
                'title' => 'GDELT 2.0 Event Export ' . $date,
                'author' => 'GDELT Project',
                'publisher' => 'GDELT Project',
                'source_type' => 'dataset',
                'url' => 'https://data.gdeltproject.org/events/' . $date . '.export.CSV.zip',
                'access_notes' => '新闻事件编码数据；事件为聚类线索，未经史学核验',
            ]
        );

        foreach ($clusters as $cluster) {
            try {
                $result = $this->upsertEvent($source, $sourceRef, $cluster, $date);
                if ($result['created']) $stats['events_created']++; else $stats['events_updated']++;

                // 标记原始记录已归并
                RawRecord::where('data_source_id', $source->id)
                    ->whereIn('external_id', $cluster['ids'])
                    ->update([
                        'import_status' => 'normalized',
                        'normalized_entity_type' => 'event',
                        'normalized_entity_id' => $result['event_id'],
                    ]);
            } catch (\Throwable $e) {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /** @return array{0: array<int, array<string,string>>, 1: int} */
    private function downloadAndParse(string $date, int $limit): array
    {
        if (!preg_match('/^\d{8}$/', $date)) {
            throw new \InvalidArgumentException('日期格式必须为 YYYYMMDD');
        }

        $url = 'https://data.gdeltproject.org/events/' . $date . '.export.CSV.zip';
        $dir = storage_path('app/gdelt');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $zipPath = $dir . '/' . $date . '.export.CSV.zip';

        // 已下载的日度文件直接复用，避免重复请求外部数据源
        if (is_file($zipPath) && filesize($zipPath) > 1024 * 1024) {
            $bytes = (int) filesize($zipPath);
        } else {
            $response = Http::timeout(180)->withHeaders([
                'User-Agent' => 'HistoryAtlasBot/1.0 (research)',
            ])->get($url);

            if (!$response->successful()) {
                throw new \RuntimeException('GDELT 下载失败：HTTP ' . $response->status() . ' ' . $url);
            }

            $bytes = file_put_contents($zipPath, $response->body());
            if ($bytes === false) {
                throw new \RuntimeException('GDELT 文件写入失败：' . $zipPath);
            }
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('无法打开 GDELT ZIP：' . $zipPath);
        }

        $csvName = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name && str_ends_with(strtoupper($name), '.CSV')) {
                $csvName = $name;
                break;
            }
        }
        if (!$csvName) {
            $zip->close();
            throw new \RuntimeException('GDELT ZIP 中未找到 CSV');
        }

        $content = $zip->getFromName($csvName);
        $zip->close();
        if ($content === false) {
            throw new \RuntimeException('GDELT CSV 读取失败');
        }

        $rows = [];
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        foreach ($lines as $line) {
            if ($line === '') continue;
            $fields = str_getcsv($line, "\t");
            $count = count($fields);
            if ($count >= 61) {
                $columns = self::COLUMNS;
            } elseif ($count >= 58) {
                $columns = self::COLUMNS_58;
            } else {
                continue;
            }
            $row = [];
            foreach ($columns as $i => $col) {
                $row[$col] = $fields[$i] ?? '';
            }
            $rows[] = $row;
            if (count($rows) >= $limit) break;
        }

        return [$rows, (int) $bytes];
    }

    private function storeRaw(DataSource $source, array $rows): int
    {
        $stored = 0;
        foreach (array_chunk($rows, 200) as $chunk) {
            $insert = [];
            foreach ($chunk as $row) {
                $id = trim($row['GlobalEventID'] ?? '');
                if ($id === '') continue;
                $insert[] = [
                    'data_source_id' => $source->id,
                    'external_id' => $id,
                    'record_type' => 'news_event',
                    'source_url' => $row['SOURCEURL'] ?: null,
                    'fetched_at' => now(),
                    'payload' => json_encode($row, JSON_UNESCAPED_UNICODE),
                    'payload_hash' => hash('sha256', json_encode($row)),
                    'import_status' => 'parsed',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            if ($insert) {
                // insertOrIgnore 返回真正插入的行数；重复导入时为 0
                $stored += DB::table('raw_records')->insertOrIgnore($insert);
            }
        }

        return $stored;
    }

    /** 按“根事件类型 + 行动地点”聚合，避免同一事件被 N 家媒体报道成 N 条历史事件 */
    private function cluster(array $rows, int $maxClusters): array
    {
        $clusters = [];
        foreach ($rows as $row) {
            $root = $row['EventRootCode'] ?: '00';
            $country = $row['ActionGeo_CountryCode'] ?: $row['Actor1CountryCode'] ?: 'XX';
            $geo = $row['ActionGeo_Fullname'] ?: $row['ActionGeo_ADM1Code'] ?: $country;
            $key = $root . '|' . $country . '|' . mb_substr($geo, 0, 60);

            if (!isset($clusters[$key])) {
                $clusters[$key] = [
                    'key' => $key,
                    'rows' => [],
                    'ids' => [],
                    'articles' => 0,
                    'mentions' => 0,
                    'urls' => [],
                ];
            }
            $clusters[$key]['rows'][] = $row;
            $clusters[$key]['ids'][] = $row['GlobalEventID'];
            $clusters[$key]['articles'] += (int) $row['NumArticles'];
            $clusters[$key]['mentions'] += (int) $row['NumMentions'];
            $url = $row['SOURCEURL'] ?: null;
            if ($url && count($clusters[$key]['urls']) < 5 && !in_array($url, $clusters[$key]['urls'], true)) {
                $clusters[$key]['urls'][] = $url;
            }
        }

        uasort($clusters, fn ($a, $b) => $b['articles'] <=> $a['articles']);

        return array_slice(array_values($clusters), 0, $maxClusters);
    }

    private function upsertEvent(DataSource $source, SourceReference $sourceRef, array $cluster, string $date): array
    {
        $first = $cluster['rows'][0];
        $root = $first['EventRootCode'] ?: '00';
        $quad = (int) ($first['QuadClass'] ?? 0);
        $eventType = match (true) {
            in_array($quad, [4]) => 'war',
            in_array($quad, [3]) => 'politics',
            in_array($quad, [2]) => 'economy',
            default => 'international',
        };

        $day = $first['Day'] ?: $date;
        $year = (int) substr($day, 0, 4);
        $month = (int) substr($day, 4, 2);
        $dayNum = (int) substr($day, 6, 2);

        $lat = $this->coord($first['ActionGeo_Lat'] ?? null, 90);
        $lng = $this->coord($first['ActionGeo_Long'] ?? null, 180);
        if ($lat === null || $lng === null) {
            $lat = $this->coord($first['Actor1Geo_Lat'] ?? null, 90);
            $lng = $this->coord($first['Actor1Geo_Long'] ?? null, 180);
        }

        $location = $first['ActionGeo_Fullname'] ?: ($first['Actor1Geo_Fullname'] ?: null);
        $rootLabel = self::ROOT_LABELS[$root] ?? ('CAMEO ' . $root);
        $actor1 = $first['Actor1Name'] ?: '未知行为体';
        $actor2 = $first['Actor2Name'] ?: '未知行为体';
        $articles = (int) $cluster['articles'];

        $importance = match (true) {
            $articles >= 50 => 5,
            $articles >= 20 => 4,
            $articles >= 5 => 3,
            default => 2,
        };

        $externalId = 'gdelt:' . $date . ':' . substr(sha1($cluster['key']), 0, 16);
        $period = HistoricalPeriod::where('start_year', '<=', $year)
            ->where('end_year', '>=', $year)->value('id');

        $event = HistoricalEvent::updateOrCreate(
            ['external_id' => $externalId],
            [
                'title' => 'GDELT 新闻聚类：' . $rootLabel . ' · ' . ($location ?: $first['ActionGeo_CountryCode'] ?: '全球'),
                'title_en' => $actor1 . ' / ' . $actor2 . ' / ' . $root,
                'event_type' => $eventType,
                'period_id' => $period,
                'start_year' => $year,
                'start_month' => $month ?: null,
                'start_day' => $dayNum ?: null,
                'year_precision' => 'day',
                'location_name' => $location,
                'latitude' => $lat,
                'longitude' => $lng,
                'importance' => $importance,
                'summary' => "行为体：{$actor1} → {$actor2}；CAMEO 根代码 {$root}（{$rootLabel}）；聚合报道 {$articles} 篇。",
                'detail' => '本条目由 GDELT 日度新闻事件编码按“根事件类型 + 行动地点”聚合得到，仅代表新闻线索，未经史学核验，不作为已核实历史事实。原始报道数量：' . $articles . '；示例来源：' . implode('、', $cluster['urls']),
                'status' => 0,
                'confidence_level' => 'uncertain',
                'controversy_note' => 'GDELT 新闻编码聚类，存在重复报道、编码误差与宣传噪音；需人工核验后再发布。',
            ]
        );

        // 区域关联
        $regionKey = self::COUNTRY_REGIONS[$first['ActionGeo_CountryCode'] ?? ''] ?? null;
        if ($regionKey) {
            $regionId = DB::table('regions')->where('external_id', $regionKey)->value('id')
                ?? DB::table('regions')->where('name_en', 'like', '%' . $regionKey . '%')->value('id');
            if ($regionId) {
                DB::table('event_regions')->updateOrInsert(
                    ['event_id' => $event->id, 'region_id' => $regionId],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        // 来源关联
        DB::table('entity_sources')->updateOrInsert(
            ['entity_type' => 'event', 'entity_id' => $event->id, 'source_reference_id' => $sourceRef->id],
            ['note' => 'GDELT 日度导出 ' . $date, 'verified' => false, 'created_at' => now(), 'updated_at' => now()]
        );

        // 外部 ID 映射
        ExternalEntityMap::updateOrCreate(
            ['data_source_id' => $source->id, 'entity_type' => 'event', 'external_id' => $externalId],
            [
                'entity_id' => $event->id,
                'external_url' => 'https://data.gdeltproject.org/events/' . $date . '.export.CSV.zip',
                'match_method' => 'external_id',
                'match_confidence' => 1.000,
                'is_primary' => true,
            ]
        );

        return ['created' => $event->wasRecentlyCreated, 'event_id' => $event->id];
    }

    private function coord(?string $value, int $max): ?float
    {
        if ($value === null || $value === '') return null;
        $f = (float) $value;
        if (!is_finite($f) || abs($f) > $max) {
            return null;
        }
        // GDELT 缺失坐标常写 0；0,0 不作为有效历史地点
        if (abs($f) < 0.0001) {
            return null;
        }

        return $f;
    }
}
