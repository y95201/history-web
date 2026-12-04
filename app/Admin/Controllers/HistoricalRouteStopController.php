<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalRouteStopService;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalRoute;
use App\Models\History\HistoricalRouteStop;
use App\Models\History\SourceReference;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史路线节点管理
 *
 * @property HistoricalRouteStopService $service
 */
class HistoricalRouteStopController extends AdminController
{
    protected string $serviceName = HistoricalRouteStopService::class;

    public function list()
    {
        $routes = HistoricalRoute::query()->orderBy('id')->pluck('name', 'id')->toArray();

        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->SelectControl('route_id', '所属路线')->options($routes)->searchable()->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('route.name', '所属路线'),
                amis()->TableColumn('sequence', '序号')->sortable(),
                amis()->TableColumn('label', '节点名称'),
                amis()->TableColumn('place.name', '关联地点'),
                amis()->TableColumn('arrival_year', '到达年'),
                amis()->TableColumn('departure_year', '离开年'),
                amis()->TableColumn('evidence_level', '证据等级')->type('mapping')->map(HistoricalRoute::EVIDENCE_LEVELS),
                amis()->TableColumn('segment_unknown', '前段未知')->type('mapping')->map(['0' => '否', '1' => '是']),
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
        $routes = HistoricalRoute::query()->orderBy('id')->pluck('name', 'id')->toArray();
        $places = HistoricalPlace::query()->pluck('name', 'id')->toArray();
        $sources = SourceReference::query()->pluck('title', 'id')->toArray();

        return $this->baseForm()->body([
            amis()->Alert()->body(
                '节点按「序号」从小到大连接。若某节点与上一节点之间的路段没有史料记载，请勾选「前段路径未知」，系统将以断开/虚线呈现，不得凭空补点。'
            ),

            amis()->Group()->body([
                amis()->SelectControl('route_id', '所属路线')->options($routes)->searchable()->required(),
                amis()->NumberControl('sequence', '节点顺序')->min(0)->value(1)->required(),
            ]),
            amis()->Group()->body([
                amis()->SelectControl('place_id', '关联地点（可选）')->options($places)->searchable()->clearable(),
                amis()->TextControl('label', '节点显示名称'),
            ]),

            amis()->Group()->body([
                amis()->NumberControl('arrival_year', '到达年份（负数=公元前）'),
                amis()->NumberControl('departure_year', '离开年份'),
                amis()->SelectControl('time_precision', '时间精度')->options([
                    ['label' => '精确', 'value' => 'exact'],
                    ['label' => '近似', 'value' => 'approximate'],
                    ['label' => '存疑', 'value' => 'uncertain'],
                ])->value('approximate'),
            ]),

            amis()->Group()->body([
                amis()->NumberControl('latitude', '纬度（-90 ~ 90）')->step(0.0001),
                amis()->NumberControl('longitude', '经度（-180 ~ 180）')->step(0.0001),
            ]),
            amis()->TextareaControl('description', '节点说明')->rows(2),

            amis()->Group()->body([
                amis()->SelectControl('evidence_level', '证据等级')
                    ->options($this->options(HistoricalRoute::EVIDENCE_LEVELS))
                    ->value('documented'),
                amis()->SelectControl('source_reference_id', '来源文献')->options($sources)->searchable()->clearable(),
            ]),

            amis()->Group()->body([
                amis()->SwitchControl('segment_unknown', '前段路径未知'),
                amis()->SwitchControl('is_pivot', '关键节点（强调显示）'),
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

    private function options(array $dict): array
    {
        $options = [];
        foreach ($dict as $value => $label) {
            $options[] = ['label' => $label, 'value' => $value];
        }
        return $options;
    }
}
