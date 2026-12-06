<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Models\Data\ImportRun;
use App\Services\DataSources\WikidataJsonImporter;
use App\Services\DataSources\WikidataImporter;
use Illuminate\Console\Command;

class ImportWikidataJson extends Command
{
    protected $signature = 'history:wikidata:import-json
        {--dataset=people : 数据集：people/places/polities/works/events}
        {--path= : JSON 根目录，默认 storage/app/wikidata}
        {--limit=0 : 最多处理多少条记录，0=全部}';

    protected $description = '导入 Wikidata JSON 文件：原始层 + 标准化草稿';

    public function handle(WikidataJsonImporter $importer): int
    {
        $source = DataSource::where('key', 'wikidata')->firstOrFail();

        $dataset = (string) $this->option('dataset');
        $path = (string) ($this->option('path') ?: storage_path('app/wikidata'));
        $limit = max(0, (int) $this->option('limit'));

        if (!isset(WikidataImporter::DATASET_TYPES[$dataset])) {
            $this->error('未知数据集：' . $dataset . '（可选：' . implode('/', array_keys(WikidataImporter::DATASET_TYPES)) . '）');

            return self::FAILURE;
        }

        $run = ImportRun::create([
            'data_source_id' => $source->id,
            'command' => 'history:wikidata:import-json',
            'status' => 'running',
            'started_at' => now(),
            'triggered_by' => 'cli',
        ]);

        try {
            $stats = $importer->import($source, $run, $dataset, $path, $limit);

            $run->update([
                'status' => $stats['failed'] > 0 ? 'partial' : 'success',
                'finished_at' => now(),
                'stats' => $stats,
            ]);

            $this->table(array_keys($stats), [array_values($stats)]);
            $this->info('导入完成。新建实体为草稿（status=0），需人工核验后才公开。');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
                'error_message' => $e->getMessage(),
            ]);
            $this->error('导入失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
