<?php

namespace App\Services\Admin;

use App\Models\History\KnowledgeRelation;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 知识关系
 *
 * @method KnowledgeRelation getModel()
 * @method KnowledgeRelation|\Illuminate\Database\Query\Builder query()
 */
class KnowledgeRelationService extends AdminService
{
	protected string $modelName = KnowledgeRelation::class;
}