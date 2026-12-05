<?php

namespace App\Console\Commands;

use App\Models\Data\DataSource;
use App\Services\DataSources\DataSourceCatalog;
use Illuminate\Console\Command;

class SyncDataSources extends Command
{
    protected $signature = 'history:source:sync';

    protected $description = '同步数据源目录（不抓取数据，只更新授权、覆盖范围与接入状态元数据）';

    public function handle(): int
    {
        $created = 0;
        $updated = 0;

        foreach (DataSourceCatalog::all() as $row) {
            $source = DataSource::where('key', $row['key'])->first();
            if ($source) {
                // 保留运行期状态与最近同步时间，不用目录静态值覆盖
                $row['status'] = $source->status;
                $row['last_synced_at'] = $source->last_synced_at;
                $source->update($row);
                $updated++;
            } else {
                DataSource::create($row);
                $created++;
            }
        }

        $this->info("数据源目录同步完成：新增 {$created}，更新 {$updated}。");
        $this->table(
            ['key', '名称', '授权', '商业使用', '署名', '状态'],
            DataSource::orderBy('id')->get()->map(fn ($s) => [
                $s->key, $s->name, $s->license, $s->commercial_use_allowed === null ? '待核' : ($s->commercial_use_allowed ? '允许' : '禁止'),
                $s->attribution_required ? '需要' : '不需要', $s->status,
            ])->all()
        );

        return self::SUCCESS;
    }
}
