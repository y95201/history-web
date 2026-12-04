<?php

namespace App\Admin\Controllers;

use App\Admin\Services\KnowledgeRelationService;
use App\Models\History\SourceReference;
use App\Support\KnowledgeTypes;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 知识关系管理
 *
 * @property KnowledgeRelationService $service
 */
class KnowledgeRelationController extends AdminController
{
    protected string $serviceName = KnowledgeRelationService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([
                $this->createButton(),
                ...$this->baseHeaderToolBar(),
            ])
            ->filter($this->baseFilter()->body([
                amis()->SelectControl('relation_type', '关系类型')
                    ->options($this->relationTypeOptions())
                    ->clearable(),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('source_type', '主体类型')->type('mapping')->map(KnowledgeTypes::ENTITY_TYPES),
                amis()->TableColumn('source_id', '主体ID'),
                amis()->TableColumn('relation_type', '关系')->type('mapping')->map(KnowledgeTypes::RELATION_TYPES),
                amis()->TableColumn('target_type', '客体类型')->type('mapping')->map(KnowledgeTypes::ENTITY_TYPES),
                amis()->TableColumn('target_id', '客体ID'),
                amis()->TableColumn('confidence_level', '可信度')->type('mapping')->map(KnowledgeTypes::CONFIDENCE),
                amis()->TableColumn('start_year', '起始年'),
                amis()->TableColumn('end_year', '结束年'),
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
        $entities = KnowledgeRelationService::entityOptions();
        $sources = SourceReference::query()->pluck('title', 'id')->toArray();

        return $this->baseForm()->body([
            amis()->Alert()->body('关系采用单一权威方向存储：如「孔子 —创作→ 《论语》」。反向展示由系统自动推导，请勿重复添加相反方向。'),

            amis()->SelectControl('source_entity', '主体实体')
                ->options($entities)
                ->searchable()
                ->required(),
            amis()->SelectControl('relation_type', '关系类型')
                ->options($this->relationTypeOptions())
                ->required(),
            amis()->SelectControl('target_entity', '客体实体')
                ->options($entities)
                ->searchable()
                ->required(),

            amis()->Group()->body([
                amis()->NumberControl('start_year', '关系有效起始年（可选）'),
                amis()->NumberControl('end_year', '关系有效结束年（可选）'),
            ]),
            amis()->SelectControl('time_precision', '时间精度')->options([
                ['label' => '精确', 'value' => 'exact'],
                ['label' => '近似', 'value' => 'approximate'],
                ['label' => '存疑', 'value' => 'uncertain'],
            ])->value('exact'),

            amis()->SelectControl('confidence_level', '可信度')
                ->options($this->confidenceOptions())
                ->value('probable')
                ->required(),
            amis()->SelectControl('source_reference_id', '来源文献')
                ->options($sources)
                ->searchable()
                ->clearable(),
            amis()->TextareaControl('source_note', '来源说明 / 争议说明')->rows(2),
            amis()->TextareaControl('description', '关系描述')->rows(2),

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

    private function relationTypeOptions(): array
    {
        $options = [];
        foreach (KnowledgeTypes::RELATION_TYPES as $value => $label) {
            $options[] = ['label' => $label, 'value' => $value];
        }
        return $options;
    }

    private function confidenceOptions(): array
    {
        $options = [];
        foreach (KnowledgeTypes::CONFIDENCE as $value => $label) {
            $options[] = ['label' => $label, 'value' => $value];
        }
        return $options;
    }
}
