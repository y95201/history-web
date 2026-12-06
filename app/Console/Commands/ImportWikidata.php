<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Models\Data\ImportRun;
use App\Services\DataSources\WikidataConnector;
use App\Services\DataSources\WikidataImporter;
use Illuminate\Console\Command;

class ImportWikidata extends Command
{
    protected $signature = 'history:wikidata:import
        {--preset=people : 预设类型：people/places/polities/works/events}
        {--limit=20 : 本次最多处理多少条}
        {--year=1900 : 年份型预设的查询年份}
        {--check : 只检测连通性，不导入}';

    protected $description = '从 Wikidata SPARQL 导入试点数据（原始层 + 标准化层）';

    public function handle(WikidataConnector $connector, WikidataImporter $importer): int
    {
        $source = DataSource::where('key', 'wikidata')->firstOrFail();
        $preset = (string) $this->option('preset');
        $limit = max(1, min((int) $this->option('limit'), 200));
        $year = max(1800, min((int) $this->option('year'), 2026));

        if ($this->option('check')) {
            $ok = $connector->isReachable();
            if ($ok) {
                $this->line('Wikidata SPARQL 可访问，使用端点：' . $connector->endpoint());
            } else {
                $this->line('候选端点均不可访问：' . implode('、', $connector->endpoints()));
                $this->line('可通过 WIKIDATA_SPARQL_ENDPOINT 指定代理或自建镜像。');
            }
            $source->update(['status' => $ok ? 'connected' : 'blocked']);
            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $run = ImportRun::create([
            'data_source_id' => $source->id,
            'command' => 'history:wikidata:import',
            'status' => 'running',
            'started_at' => now(),
            'triggered_by' => 'cli',
        ]);

        try {
            if (!$connector->isReachable()) {
                throw new \RuntimeException(
                    '候选 SPARQL 端点均不可访问：' . implode('、', $connector->endpoints())
                    . '。可用 WIKIDATA_SPARQL_ENDPOINT 指定可达的代理或镜像后重试。'
                );
            }

            $stats = $importer->import($source, $run, $preset, $limit, $year);

            $run->update([
                'status' => $stats['failed'] > 0 ? 'partial' : 'success',
                'finished_at' => now(),
                'stats' => $stats,
            ]);
            $source->update(['status' => 'connected', 'last_synced_at' => now()]);

            $this->table(array_keys($stats), [array_values($stats)]);
            $this->info('Wikidata 试点导入完成，使用端点：' . $connector->endpoint());
            if ($stats['normalized'] > 0) {
                $this->line('新建实体为草稿状态（status=0），不会直接公开。');
            } else {
                $this->line('本次未产生可标准化实体，仅记录原始层。');
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
                'error_message' => $e->getMessage(),
                'stats' => [],
            ]);
            $source->update(['status' => 'blocked']);
            $this->error('Wikidata 导入失败：' . $e->getMessage());
            $this->warn('原始记录与运行日志已保留，可修复网络后重试；本次未写入任何伪造数据。');

            return self::FAILURE;
        }
    }
}
