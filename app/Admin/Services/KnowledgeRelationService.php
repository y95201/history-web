<?php

namespace App\Admin\Services;

use App\Models\History\KnowledgeRelation;
use App\Support\KnowledgeTypes;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method KnowledgeRelation getModel()
 * @method KnowledgeRelation|Builder query()
 */
class KnowledgeRelationService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = KnowledgeRelation::class;
    }

    public function searchable($query)
    {
        $type = request('relation_type');
        $query->when($type, fn ($q) => $q->where('relation_type', $type));
        $query->orderByDesc('id');
    }

    /**
     * 所有可关联实体的下拉选项：'person:1' => '人物 · 孔子'
     */
    public static function entityOptions(): array
    {
        $options = [];
        foreach (KnowledgeTypes::ENTITY_MODELS as $type => $class) {
            $label = KnowledgeTypes::entityLabel($type);
            foreach ($class::query()->limit(500)->get() as $model) {
                $name = $model->name ?? $model->title ?? ('#' . $model->id);
                $options[$type . ':' . $model->id] = "{$label} · {$name}";
            }
        }
        return $options;
    }
}
