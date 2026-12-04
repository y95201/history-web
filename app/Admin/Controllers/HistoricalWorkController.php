<?php

namespace App\Admin\Controllers;

use App\Admin\Services\HistoricalWorkService;
use App\Models\History\Civilization;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property HistoricalWorkService $service
 */
class HistoricalWorkController extends AdminController
{
    protected string $serviceName = HistoricalWorkService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('title', '标题')->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('title', '作品名称'),
                amis()->TableColumn('work_type', '类型'),
                amis()->TableColumn('creator_display', '创作者'),
                amis()->TableColumn('created_year', '创作年份'),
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
                amis()->TextControl('title', '作品名称')->required(),
                amis()->TextControl('title_en', '外文名称'),
            ]),
            amis()->TextControl('original_title', '原始名称'),
            amis()->TextControl('alternative_titles', '其他译名（逗号分隔）'),
            amis()->SelectControl('work_type', '作品类型')->options([
                ['label' => '书籍', 'value' => 'book'],
                ['label' => '绘画', 'value' => 'painting'],
                ['label' => '雕塑', 'value' => 'sculpture'],
                ['label' => '建筑', 'value' => 'architecture'],
                ['label' => '音乐', 'value' => 'music'],
                ['label' => '诗歌', 'value' => 'poetry'],
                ['label' => '文物', 'value' => 'artifact'],
                ['label' => '其他', 'value' => 'other'],
            ])->value('other'),

            amis()->Group()->body([
                amis()->NumberControl('creation_start_year', '创作起始年'),
                amis()->NumberControl('creation_end_year', '创作结束年'),
            ]),
            amis()->Group()->body([
                amis()->TextControl('creator_display', '创作者（展示文本）'),
                amis()->TextControl('origin_location', '创作地'),
            ]),
            amis()->SelectControl('civilization_id', '所属文明')->options($civilizations),

            amis()->TextareaControl('description', '作品介绍')->rows(3),
            amis()->TextareaControl('content', '作品内容/摘要')->rows(3),
            amis()->TextControl('license', '授权说明'),
            amis()->SelectControl('copyright_status', '版权状态')->options([
                ['label' => '公有领域', 'value' => 'public_domain'],
                ['label' => '受版权保护', 'value' => 'copyrighted'],
                ['label' => '未知', 'value' => 'unknown'],
            ]),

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
