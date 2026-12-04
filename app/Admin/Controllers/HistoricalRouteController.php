<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalRouteService;
use App\Models\History\Civilization;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalRoute;
use App\Models\History\PoliticalEntity;
use App\Models\History\SourceReference;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史路线管理
 *
 * @property HistoricalRouteService $service
 */
class HistoricalRouteController extends AdminController
{
    protected string $serviceName = HistoricalRouteService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('name', '路线名称')->clearable(),
                amis()->SelectControl('route_type', '路线类型')
                    ->options($this->options(HistoricalRoute::ROUTE_TYPES))
                    ->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('name', '路线名称'),
                amis()->TableColumn('route_type', '类型')->type('mapping')->map(HistoricalRoute::ROUTE_TYPES),
                amis()->TableColumn('start_year', '起始年')->sortable(),
                amis()->TableColumn('end_year', '结束年'),
                amis()->TableColumn('evidence_level', '证据等级')->type('mapping')->map(HistoricalRoute::EVIDENCE_LEVELS),
                amis()->TableColumn('confidence_level', '可信度')->type('mapping')->map(HistoricalRoute::CONFIDENCE_LEVELS),
                amis()->TableColumn('civilization.name', '相关文明'),
                amis()->TableColumn('source_reference.title', '来源文献'),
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
        $places = HistoricalPlace::query()->pluck('name', 'id')->toArray();
        $civilizations = Civilization::query()->pluck('name', 'id')->toArray();
        $entities = PoliticalEntity::query()->pluck('name', 'id')->toArray();
        $sources = SourceReference::query()->pluck('title', 'id')->toArray();

        return $this->baseForm()->body([
            amis()->Alert()->body(
                '路线与人物、事件、文明/政权的关联统一在「历史数据管理 → 知识关系」中维护，避免出现两套关系数据。'
            ),

            amis()->Group()->body([
                amis()->TextControl('name', '路线名称')->required(),
                amis()->TextControl('original_name', '原始名称'),
            ]),
            amis()->TextControl('alternative_names', '别名（逗号分隔）'),
            amis()->SelectControl('route_type', '路线类型')
                ->options($this->options(HistoricalRoute::ROUTE_TYPES))
                ->required(),

            amis()->Group()->body([
                amis()->NumberControl('start_year', '起始年份（负数=公元前）'),
                amis()->NumberControl('end_year', '结束年份'),
                amis()->SelectControl('time_precision', '时间精度')->options([
                    ['label' => '精确', 'value' => 'exact'],
                    ['label' => '近似', 'value' => 'approximate'],
                    ['label' => '存疑', 'value' => 'uncertain'],
                ])->value('approximate'),
            ]),

            amis()->Group()->body([
                amis()->SelectControl('start_place_id', '起点地点')->options($places)->searchable()->clearable(),
                amis()->SelectControl('end_place_id', '终点地点')->options($places)->searchable()->clearable(),
            ]),
            amis()->Group()->body([
                amis()->SelectControl('civilization_id', '相关文明')->options($civilizations)->searchable()->clearable(),
                amis()->SelectControl('political_entity_id', '相关政权')->options($entities)->searchable()->clearable(),
            ]),

            amis()->TextareaControl('description', '路线简介')->rows(3),
            amis()->TextareaControl('historical_background', '历史背景')->rows(3),
            amis()->TextareaControl('route_geometry', 'GeoJSON LineString 路径数据（可选，粘贴后自动校验）')->rows(3),

            amis()->Group()->body([
                amis()->SelectControl('evidence_level', '证据等级')
                    ->options($this->options(HistoricalRoute::EVIDENCE_LEVELS))
                    ->value('reconstructed')
                    ->required(),
                amis()->SelectControl('confidence_level', '可信度')
                    ->options($this->options(HistoricalRoute::CONFIDENCE_LEVELS))
                    ->value('medium'),
            ]),
            amis()->SelectControl('source_reference_id', '来源文献')
                ->options($sources)->searchable()->clearable(),
            amis()->TextareaControl('uncertainty_note', '不确定性说明（哪些路段是推测/未知）')->rows(2),

            amis()->Group()->body([
                amis()->TextControl('display_color', '轨迹颜色（如 #e08a3c）'),
                amis()->NumberControl('display_width', '轨迹宽度')->step(0.1)->value(1.6),
                amis()->SelectControl('line_style', '线型')->options([
                    ['label' => '实线', 'value' => 'solid'],
                    ['label' => '虚线', 'value' => 'dashed'],
                ])->value('solid'),
            ]),

            amis()->Group()->body([
                amis()->NumberControl('sort_order', '排序')->value(0),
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

    /** 字典 → amis 选项 */
    private function options(array $dict): array
    {
        $options = [];
        foreach ($dict as $value => $label) {
            $options[] = ['label' => $label, 'value' => $value];
        }
        return $options;
    }
}
