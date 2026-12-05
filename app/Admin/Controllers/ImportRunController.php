<?php

namespace App\Admin\Controllers;

use App\Admin\Services\ImportRunService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property ImportRunService $service
 */
class ImportRunController extends AdminController
{
    protected string $serviceName = ImportRunService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar($this->baseHeaderToolBar())
            ->filter($this->baseFilter()->body([
                amis()->TextControl('command', '命令')->clearable(),
                amis()->SelectControl('status', '状态')->clearable()->options([
                    ['label' => '运行中', 'value' => 'running'],
                    ['label' => '成功', 'value' => 'success'],
                    ['label' => '部分失败', 'value' => 'partial'],
                    ['label' => '失败', 'value' => 'failed'],
                ]),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('dataSource.name', '数据源'),
                amis()->TableColumn('command', '命令'),
                amis()->TableColumn('status', '状态')->type('mapping')->map([
                    'running' => '运行中', 'success' => '成功', 'partial' => '部分失败', 'failed' => '失败',
                ]),
                amis()->TableColumn('started_at', '开始时间'),
                amis()->TableColumn('finished_at', '结束时间'),
                amis()->TableColumn('stats', '统计')->type('json'),
                amis()->TableColumn('error_message', '错误')->type('tpl')->tpl('<span class="text-danger">${error_message}</span>'),
                $this->rowActions([$this->rowShowButton()]),
            ]);

        return $this->baseList($crud);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
