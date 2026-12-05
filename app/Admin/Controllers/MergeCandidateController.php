<?php

namespace App\Admin\Controllers;

use App\Admin\Services\MergeCandidateService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property MergeCandidateService $service
 */
class MergeCandidateController extends AdminController
{
    protected string $serviceName = MergeCandidateService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar($this->baseHeaderToolBar())
            ->filter($this->baseFilter()->body([
                amis()->SelectControl('entity_type', '实体类型')->clearable()->options([
                    ['label' => '人物', 'value' => 'person'],
                ]),
                amis()->SelectControl('status', '状态')->clearable()->options([
                    ['label' => '待审核', 'value' => 'pending'],
                    ['label' => '已合并', 'value' => 'merged'],
                    ['label' => '已拒绝', 'value' => 'rejected'],
                ]),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('entity_type', '实体类型'),
                amis()->TableColumn('primary_entity_id', '主实体 ID'),
                amis()->TableColumn('candidate_entity_id', '候选实体 ID'),
                amis()->TableColumn('score', '相似度'),
                amis()->TableColumn('reason', '依据'),
                amis()->TableColumn('status', '状态')->type('mapping')->map([
                    'pending' => '待审核', 'merged' => '已合并', 'rejected' => '已拒绝',
                ]),
                $this->rowActions([$this->rowEditButton(), $this->rowShowButton()]),
            ]);

        return $this->baseList($crud);
    }

    public function form()
    {
        return $this->baseForm()->body([
            amis()->SelectControl('status', '审核结果')->options([
                ['label' => '待审核', 'value' => 'pending'],
                ['label' => '已合并', 'value' => 'merged'],
                ['label' => '已拒绝', 'value' => 'rejected'],
            ])->required(),
            amis()->TextareaControl('reason', '审核备注')->rows(3),
        ]);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }
}
