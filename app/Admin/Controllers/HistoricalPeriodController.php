<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalPeriodService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property HistoricalPeriodService $service
 */
class HistoricalPeriodController extends AdminController
{
    protected string $serviceName = HistoricalPeriodService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('name', '时期名称')->clearable()->placeholder('请输入时期名称'),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('name', '时期名称'),
                amis()->TableColumn('name_en', '英文名称'),
                amis()->TableColumn('start_year', '开始年份')->sortable(),
                amis()->TableColumn('end_year', '结束年份')->sortable(),
                amis()->TableColumn('description', '简介')->type('tpl')->tpl('${description | raw}')->width(200),
                amis()->TableColumn('status', '状态')->type('mapping')->map(['0' => '已下线', '1' => '已发布']),
                $this->rowActions([
                    $this->rowEditButton(),
                    $this->rowDeleteButton(),
                ]),
            ]);

        return $this->baseList($crud);
    }

    public function form()
    {
        return $this->baseForm()->body([
            amis()->TextControl('name', '时期名称')->required(),
            amis()->TextControl('name_en', '英文名称'),
            amis()->Group()->body([
                amis()->NumberControl('start_year', '开始年份（负数=公元前）')->required(),
                amis()->NumberControl('end_year', '结束年份')->required(),
            ]),
            amis()->TextareaControl('description', '简介')->rows(3),
            amis()->NumberControl('sort_order', '排序')->value(0),
            amis()->SelectControl('status', '状态')->options([
                ['label' => '已发布', 'value' => 1],
                ['label' => '已下线', 'value' => 0],
            ])->value(1),
        ]);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
