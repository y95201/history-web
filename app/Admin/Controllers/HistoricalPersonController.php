<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalPersonService;
use App\Models\History\Civilization;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property HistoricalPersonService $service
 */
class HistoricalPersonController extends AdminController
{
    protected string $serviceName = HistoricalPersonService::class;

    public function list()
    {
        $civilizations = Civilization::query()->pluck('name', 'id')->toArray();

        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('name', '姓名')->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('name', '姓名'),
                amis()->TableColumn('other_names', '别名'),
                amis()->TableColumn('civilization.name', '所属文明'),
                amis()->TableColumn('birth_year', '出生年份')->sortable(),
                amis()->TableColumn('death_year', '逝世年份'),
                amis()->TableColumn('category', '分类'),
                amis()->TableColumn('importance', '重要性'),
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
                amis()->TextControl('name', '姓名')->required(),
                amis()->TextControl('name_en', '英文姓名'),
            ]),
            amis()->TextControl('other_names', '别名/字号/谥号（逗号分隔）'),
            amis()->SelectControl('gender', '性别')->options([
                ['label' => '男', 'value' => 'male'],
                ['label' => '女', 'value' => 'female'],
            ]),

            amis()->Group()->body([
                amis()->SelectControl('civilization_id', '所属文明')->options($civilizations),
                amis()->TextControl('category', '分类（政治家/军事家/思想家/艺术家等）'),
            ]),

            amis()->Group()->body([
                amis()->NumberControl('birth_year', '出生年份（负数=公元前）'),
                amis()->NumberControl('death_year', '逝世年份'),
            ]),

            amis()->Group()->body([
                amis()->TextControl('birth_place', '出生地'),
                amis()->NumberControl('birth_latitude', '出生纬度'),
                amis()->NumberControl('birth_longitude', '出生经度'),
            ]),

            amis()->TextControl('occupation', '身份/职业'),
            amis()->TextareaControl('summary', '简介')->rows(3),
            amis()->RichTextControl('biography', '详细生平'),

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
