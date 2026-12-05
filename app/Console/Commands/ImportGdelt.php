<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Models\Data\ImportRun;
use App\Services\DataSources\GdeltImporter;
use Illuminate\Console\Command;

class ImportGdelt extends Command
{
    protected $signature = 'history:gdelt:import
        {--date=20240101 : GDELT 日度文件日期 YYYYMMDD}
        {--limit=1000 : 最多解析多少条原始新闻事件}
        {--clusters=25 : 最多生成多少个新闻聚类}';

    protected $description = '下载并导入 GDELT 日度新闻事件（原始层 + 聚类线索，默认不公开）';

    public function handle(GdeltImporter $importer): int
    {
        $source = DataSource::where('key', 'gdelt')->firstOrFail();
        $date = (string) $this->option('date');
        $limit = max(10, min((int) $this->option('limit'), 20000));

        $run = ImportRun::create([
            'data_source_id' => $source->id,
            'command' => 'history:gdelt:import',
            'status' => 'running',
            'started_at' => now(),
            'triggered_by' => 'cli',
        ]);

        try {
            $stats = $importer->run($source, $run, $date, $limit, (int) $this->option('clusters'));
            $run->update([
                'status' => $stats['failed'] > 0 ? 'partial' : 'success',
                'finished_at' => now(),
                'stats' => $stats,
            ]);
            $source->update(['status' => 'connected', 'last_synced_at' => now()]);

            $this->table(array_keys($stats), [array_values($stats)]);
            $this->info('GDELT 导入完成：原始新闻记录已入 raw_records；聚类事件为草稿（status=0），需人工核验后发布。');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed', 'finished_at' => now(),
                'error_message' => $e->getMessage(), 'stats' => [],
            ]);
            $this->error('GDELT 导入失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
