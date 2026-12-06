<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Models\Data\ImportRun;
use App\Services\DataSources\WikidataConnector;
use App\Services\DataSources\WikidataJsonExporter;
use Illuminate\Console\Command;

class ExportWikidataJson extends Command
{
    protected $signature = 'history:wikidata:export
        {--dataset=people : 数据集：people/places/polities/works/events}
        {--from=1800 : 起始年份}
        {--to=2026 : 结束年份}
        {--per-year=20 : 每个年份最多获取多少条}
        {--offset=0 : places 等非年份数据集的分页偏移}
        {--out= : 输出目录，默认 storage/app/wikidata}
        {--force : 覆盖已存在的文件}';

    protected $description = '按年份从 Wikidata 拉取数据并写成 JSON 文件（1800—2026 可分批）';

    public function handle(WikidataConnector $connector, WikidataJsonExporter $exporter): int
    {
        $source = DataSource::where('key', 'wikidata')->firstOrFail();

        $dataset = (string) $this->option('dataset');
        $from = max(1800, min((int) $this->option('from'), 2026));
        $to = max($from, min((int) $this->option('to'), 2026));
        $perYear = max(1, min((int) $this->option('per-year'), 500));
        $offset = max(0, (int) $this->option('offset'));
        $out = (string) ($this->option('out') ?: storage_path('app/wikidata'));

        $run = ImportRun::create([
            'data_source_id' => $source->id,
            'command' => 'history:wikidata:export',
            'status' => 'running',
            'started_at' => now(),
            'triggered_by' => 'cli',
        ]);

        try {
            if (!$connector->isReachable()) {
                throw new \RuntimeException(
                    '候选 SPARQL 端点均不可访问：' . implode('、', $connector->endpoints())
                );
            }

            $stats = $exporter->export($dataset, $from, $to, $perYear, $out, $offset, (bool) $this->option('force'));

            $run->update([
                'status' => $stats['failed'] > 0 ? 'partial' : 'success',
                'finished_at' => now(),
                'stats' => array_diff_key($stats, ['errors' => 1, 'manifest' => 1]) + [
                    'errors' => array_slice($stats['errors'], 0, 10),
                ],
            ]);
            $source->update(['status' => 'connected', 'last_synced_at' => now()]);

            $this->table(
                ['dataset', 'files_written', 'files_skipped', 'records', 'failed'],
                [[$dataset, $stats['files_written'], $stats['files_skipped'], $stats['records'], $stats['failed']]]
            );
            $this->info('输出目录：' . rtrim($out, '/') . '/' . $dataset);
            $this->line('端点：' . $connector->endpoint() . '；数据许可：CC0-1.0');

            foreach (array_slice($stats['errors'], 0, 5) as $error) {
                $this->warn($error);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
                'error_message' => $e->getMessage(),
            ]);
            $source->update(['status' => 'blocked']);
            $this->error('导出失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
