<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalPlaceService;
use App\Models\History\Civilization;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property HistoricalPlaceService $service
 */
class HistoricalPlaceController extends AdminController
{
    protected string $serviceName = HistoricalPlaceService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('name', '名称')->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('name', '名称'),
                amis()->TableColumn('place_type', '类型'),
                amis()->TableColumn('modern_location', '现代位置'),
                amis()->TableColumn('latitude', '纬度'),
                amis()->TableColumn('longitude', '经度'),
                amis()->TableColumn('civilization.name', '所属文明'),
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
        $civilizations = Civilization::query()->pluck('name', 'id')->toArray();

        return $this->baseForm()->body([
            amis()->Group()->body([
                amis()->TextControl('name', '历史名称')->required(),
                amis()->TextControl('name_en', '外文名称'),
            ]),
            amis()->TextControl('original_name', '原始文字名称'),
            amis()->TextControl('alternative_names', '其他译名（逗号分隔）'),
            amis()->SelectControl('place_type', '地点类型')->options([
                ['label' => '古代城市', 'value' => 'ancient_city'],
                ['label' => '都城', 'value' => 'capital'],
                ['label' => '战场', 'value' => 'battlefield'],
                ['label' => '历史建筑/纪念物', 'value' => 'monument'],
                ['label' => '考古遗址', 'value' => 'archaeological_site'],
                ['label' => '出生地', 'value' => 'birthplace'],
                ['label' => '宗教场所', 'value' => 'religious_site'],
                ['label' => '贸易中心', 'value' => 'trade_center'],
                ['label' => '其他', 'value' => 'other'],
            ])->value('other'),

            amis()->Group()->body([
                amis()->NumberControl('latitude', '纬度')->step(0.0001),
                amis()->NumberControl('longitude', '经度')->step(0.0001),
            ]),
            amis()->TextControl('modern_location', '现代地理对应（如：今陕西省西安市）'),
            amis()->TextControl('historical_region', '历史区域/古地名说明'),
            amis()->SelectControl('civilization_id', '所属文明')->options($civilizations),

            amis()->Group()->body([
                amis()->NumberControl('start_year', '起始年份（负数=公元前）'),
                amis()->NumberControl('end_year', '结束年份'),
            ]),

            amis()->TextareaControl('description', '地点简介')->rows(3),
            amis()->TextareaControl('historical_significance', '历史意义')->rows(2),

            amis()->SelectControl('status', '状态')->options([
                ['label' => '发布', 'value' => 1],
                ['label' => '下线', 'value' => 0],
            ])->value(1),
        ]);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
