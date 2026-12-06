<?php

namespace App\Services\DataSources;

use App\Models\Data\DataSource;
use App\Models\Data\ImportRun;
use App\Models\Data\RawRecord;
use Illuminate\Support\Facades\DB;

/**
 * 读取 WikidataJsonExporter 生成的 JSON 文件并导入：
 * 原始层（raw_records）与标准化层（历史实体草稿）。
 *
 * 与在线小批量导入共用同一套标准化规则，重复执行幂等。
 */
class WikidataJsonImporter
{
    public function __construct(private readonly WikidataImporter $normalizer)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function import(DataSource $source, ImportRun $run, string $dataset, string $dir, int $limit = 0): array
    {
        if (!isset(WikidataImporter::DATASET_TYPES[$dataset])) {
            throw new \InvalidArgumentException('未知数据集：' . $dataset);
        }

        $stats = $this->normalizer->emptyStats() + ['files' => 0];

        $files = glob(rtrim($dir, '/') . '/' . $dataset . '/' . $dataset . '-*.json') ?: [];
        sort($files);

        if (!$files) {
            throw new \RuntimeException('没有找到 JSON 文件：' . rtrim($dir, '/') . '/' . $dataset);
        }

        $consumed = 0;

        foreach ($files as $file) {
            $json = json_decode((string) file_get_contents($file), true);
            $records = $json['records'] ?? null;
            if (!is_array($records)) {
                $stats['failed']++;
                continue;
            }

            $fetchedAt = $json['fetched_at'] ?? now()->toIso8601String();
            $stats['files']++;

            // 同一 QID 可能因多国籍/多首都等产生多行，按 QID 去重
            $records = $this->normalizer->uniqueByQid($records);

            DB::transaction(function () use ($source, $dataset, $records, $fetchedAt, &$stats, &$consumed, $limit) {
                foreach ($records as $binding) {
                    if ($limit > 0 && $consumed >= $limit) {
                        return;
                    }

                    $qid = $this->qid($binding['item']['value'] ?? '');
                    if (!$qid) {
                        $stats['skipped']++;
                        continue;
                    }

                    $consumed++;

                    try {
                        $raw = RawRecord::updateOrCreate(
                            ['data_source_id' => $source->id, 'external_id' => $qid],
                            [
                                'record_type' => $dataset,
                                'source_url' => 'https://www.wikidata.org/wiki/' . $qid,
                                'fetched_at' => $fetchedAt,
                                'payload' => json_encode($binding, JSON_UNESCAPED_UNICODE),
                                'payload_hash' => hash('sha256', json_encode($binding)),
                                'import_status' => 'parsed',
                            ]
                        );
                        $stats['raw_fetched']++;
                        $stats['raw_stored'] += $raw->wasRecentlyCreated ? 1 : 0;

                        $result = $this->normalizer->normalize($source, $dataset, $binding, $qid);
                        $this->normalizer->tally($stats, $result);

                        $raw->update([
                            'import_status' => $result['status'] === 'skipped' ? 'skipped' : 'normalized',
                            'normalized_entity_type' => $result['entity_id'] ? WikidataImporter::DATASET_TYPES[$dataset] : null,
                            'normalized_entity_id' => $result['entity_id'],
                        ]);
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        RawRecord::updateOrCreate(
                            ['data_source_id' => $source->id, 'external_id' => $qid],
                            [
                                'record_type' => $dataset,
                                'import_status' => 'failed',
                                'error_message' => $e->getMessage(),
                            ]
                        );
                    }
                }
            });

            if ($limit > 0 && $consumed >= $limit) {
                break;
            }
        }

        return $stats;
    }

    private function qid(string $uri): ?string
    {
        if (preg_match('#/entity/(Q\d+)$#', $uri, $m)) {
            return $m[1];
        }

        return null;
    }
}
