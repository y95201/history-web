<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalEventService;
use App\Models\History\HistoricalPeriod;
use App\Models\History\PoliticalEntity;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property HistoricalEventService $service
 */
class HistoricalEventController extends AdminController
{
    protected string $serviceName = HistoricalEventService::class;

    public function list()
    {
        $periods = HistoricalPeriod::query()->active()->pluck('name', 'id')->toArray();

        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('title', '事件标题')->clearable(),
                amis()->NumberControl('start_year', '开始年份'),
                amis()->SelectControl('period_id', '历史时期')->clearable()->options($periods),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('title', '事件标题')->width(200),
                amis()->TableColumn('period.name', '历史时期'),
                amis()->TableColumn('start_year', '开始年份')->sortable(),
                amis()->TableColumn('end_year', '结束年份'),
                amis()->TableColumn('location_name', '地点'),
                amis()->TableColumn('summary', '简介')->type('tpl')->tpl('${summary | raw}')->width(250),
                amis()->TableColumn('importance', '重要性')->type('mapping')->map([1=>'一般',2=>'次要',3=>'重要',4=>'重大',5=>'关键']),
                amis()->TableColumn('status', '状态')->type('mapping')->map(['0' => '下线', '1' => '发布']),
                $this->rowActions([
                    $this->rowEditButton(),
                    $this->rowDeleteButton(),
                ]),
            ]);

        return $this->baseList($crud);
    }

    public function form()
    {
        $periods = HistoricalPeriod::query()->active()->pluck('name', 'id')->toArray();
        $entities = PoliticalEntity::query()->pluck('name', 'id')->toArray();

        return $this->baseForm()->body([
            amis()->Group()->body([
                amis()->TextControl('title', '事件标题')->required(),
                amis()->TextControl('title_en', '英文标题'),
            ]),

            amis()->Group()->body([
                amis()->SelectControl('period_id', '历史时期')->options($periods),
                amis()->SelectControl('political_entity_id', '所属政权')->options($entities),
            ]),

            amis()->Group()->body([
                amis()->NumberControl('start_year', '开始年份（负数=公元前）')->required(),
                amis()->NumberControl('start_month', '开始月份')->min(1)->max(12),
                amis()->NumberControl('start_day', '开始日')->min(1)->max(31),
            ]),
            amis()->Group()->body([
                amis()->NumberControl('end_year', '结束年份'),
                amis()->NumberControl('end_month', '结束月份')->min(1)->max(12),
                amis()->NumberControl('end_day', '结束日')->min(1)->max(31),
            ]),
            amis()->SelectControl('year_precision', '时间精度')->options([
                ['label' => '精确', 'value' => 'exact'],
                ['label' => '约略', 'value' => 'approximate'],
                ['label' => '年代', 'value' => 'decade'],
                ['label' => '世纪', 'value' => 'century'],
                ['label' => '未知', 'value' => 'unknown'],
            ])->value('year'),

            amis()->Group()->body([
                amis()->TextControl('location_name', '发生地点名称'),
                amis()->NumberControl('latitude', '纬度'),
                amis()->NumberControl('longitude', '经度'),
            ]),

            amis()->TextareaControl('summary', '事件简介')->rows(3),
            amis()->RichTextControl('detail', '详细内容'),
            amis()->RichTextControl('background', '历史背景'),
            amis()->RichTextControl('consequence', '历史影响'),
            amis()->TextareaControl('date_controversy', '时间争议说明')->rows(2),

            amis()->Group()->body([
                amis()->SelectControl('importance', '重要性')->options([
                    ['label' => '一般', 'value' => 1],
                    ['label' => '次要', 'value' => 2],
                    ['label' => '重要', 'value' => 3],
                    ['label' => '重大', 'value' => 4],
                    ['label' => '关键', 'value' => 5],
                ])->value(3),
                amis()->SelectControl('status', '状态')->options([
                    ['label' => '发布', 'value' => 1],
                    ['label' => '下线', 'value' => 0],
                ])->value(1),
            ]),
        ]);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
