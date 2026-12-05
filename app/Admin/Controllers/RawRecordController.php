<?php

namespace App\Admin\Controllers;

use App\Admin\Services\RawRecordService;
use App\Models\Data\DataSource;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property RawRecordService $service
 */
class RawRecordController extends AdminController
{
    protected string $serviceName = RawRecordService::class;

    public function list()
    {
        $sources = DataSource::query()->pluck('name', 'id')->toArray();

        $crud = $this->baseCRUD()
            ->headerToolbar($this->baseHeaderToolBar())
            ->filter($this->baseFilter()->body([
                amis()->SelectControl('data_source_id', '数据源')->clearable()->options($sources),
                amis()->TextControl('external_id', '外部 ID')->clearable(),
                amis()->SelectControl('import_status', '处理状态')->clearable()->options([
                    ['label' => '待处理', 'value' => 'pending'],
                    ['label' => '已解析', 'value' => 'parsed'],
                    ['label' => '已标准化', 'value' => 'normalized'],
                    ['label' => '已跳过', 'value' => 'skipped'],
                    ['label' => '失败', 'value' => 'failed'],
                ]),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('dataSource.name', '数据源'),
                amis()->TableColumn('external_id', '外部 ID'),
                amis()->TableColumn('record_type', '类型'),
                amis()->TableColumn('import_status', '处理状态')->type('mapping')->map([
                    'pending' => '待处理', 'parsed' => '已解析', 'normalized' => '已标准化',
                    'skipped' => '已跳过', 'failed' => '失败',
                ]),
                amis()->TableColumn('normalized_entity_type', '标准化实体类型'),
                amis()->TableColumn('normalized_entity_id', '实体 ID'),
                amis()->TableColumn('fetched_at', '获取时间'),
                $this->rowActions([$this->rowShowButton()]),
            ]);

        return $this->baseList($crud);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
