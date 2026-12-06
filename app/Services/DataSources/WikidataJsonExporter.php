<?php

namespace App\Services\DataSources;

/**
 * 把 Wikidata 的分年查询结果写成 JSON 文件，供离线导入与留存核查。
 *
 * 目录结构：
 *   {out}/people/people-1850.json
 *   {out}/polities/polities-1900.json
 *   {out}/places/places-batch-0.json
 *   {out}/{dataset}/manifest.json
 */
class WikidataJsonExporter
{
    public const YEAR_DATASETS = ['people', 'polities', 'works', 'events', 'revolutions', 'coups', 'treaties', 'disasters'];

    public function __construct(private readonly WikidataConnector $connector)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(
        string $dataset,
        int $fromYear,
        int $toYear,
        int $perYear,
        string $outDir,
        int $offset = 0,
        bool $force = false,
    ): array {
        if (!isset(WikidataImporter::DATASET_TYPES[$dataset])) {
            throw new \InvalidArgumentException('未知数据集：' . $dataset);
        }

        $dir = rtrim($outDir, '/') . '/' . $dataset;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('无法创建目录：' . $dir);
        }

        $yearBased = in_array($dataset, self::YEAR_DATASETS, true);
        $stats = [
            'dataset' => $dataset,
            'files_written' => 0,
            'files_skipped' => 0,
            'records' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $targets = $yearBased ? range($fromYear, $toYear) : [null];

        foreach ($targets as $year) {
            $file = $yearBased
                ? sprintf('%s/%s-%d.json', $dir, $dataset, $year)
                : sprintf('%s/%s-batch-%d.json', $dir, $dataset, $offset);

            if (!$force && is_file($file) && filesize($file) > 2) {
                $stats['files_skipped']++;
                continue;
            }

            try {
                $records = $this->fetchWithRetry(
                    $this->connector->preset($dataset, $perYear, $year, $offset)
                );

                $payload = [
                    'dataset' => $dataset,
                    'year' => $year,
                    'source' => 'wikidata',
                    'endpoint' => $this->connector->endpoint(),
                    'license' => 'CC0-1.0',
                    'fetched_at' => now()->toIso8601String(),
                    'count' => count($records),
                    'records' => $records,
                ];

                file_put_contents(
                    $file,
                    json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)
                );

                $stats['files_written']++;
                $stats['records'] += count($records);
            } catch (\Throwable $e) {
                $stats['failed']++;
                $stats['errors'][] = ($year ?? 'batch') . ': ' . $e->getMessage();
            }

            // 对公共 SPARQL 服务保持克制，逐次请求之间留间隔
            usleep(200000);
        }

        $manifest = $this->writeManifest($dir, $dataset, $fromYear, $toYear, $perYear, $offset);
        $stats['manifest'] = $manifest;

        return $stats;
    }

    /**
     * 公共端点有查询时间预算（例如 60 秒内 30 秒），触发 429 时退避后重试一次。
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchWithRetry(string $sparql): array
    {
        try {
            return $this->connector->query($sparql);
        } catch (\Throwable $e) {
            if (!str_contains($e->getMessage(), '429')) {
                throw $e;
            }

            sleep(5);

            return $this->connector->query($sparql);
        }
    }

    /**
     * 依据目录内实际文件生成清单，便于复查数据来源与时间范围。
     *
     * @return array<string, mixed>
     */
    private function writeManifest(string $dir, string $dataset, int $fromYear, int $toYear, int $perYear, int $offset): array
    {
        $files = glob($dir . '/' . $dataset . '-*.json') ?: [];
        sort($files);

        $entries = [];
        $total = 0;
        foreach ($files as $file) {
            $json = json_decode((string) file_get_contents($file), true);
            $entries[] = [
                'file' => basename($file),
                'year' => $json['year'] ?? null,
                'count' => $json['count'] ?? null,
                'fetched_at' => $json['fetched_at'] ?? null,
            ];
            $total += (int) ($json['count'] ?? 0);
        }

        $manifest = [
            'dataset' => $dataset,
            'source' => 'wikidata',
            'endpoint' => $this->connector->endpoint(),
            'license' => 'CC0-1.0',
            'from_year' => $fromYear,
            'to_year' => $toYear,
            'per_year' => $perYear,
            'offset' => $offset,
            'files' => count($entries),
            'records' => $total,
            'generated_at' => now()->toIso8601String(),
            'entries' => $entries,
        ];

        file_put_contents(
            $dir . '/manifest.json',
            json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return $manifest;
    }
}
