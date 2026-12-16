<?php

namespace App\Services\Admin;

use App\Models\History\PoliticalEntity;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 政权/国家 
 *
 * @method PoliticalEntitie getModel()
 * @method PoliticalEntitie|\Illuminate\Database\Query\Builder query()
 */
class PoliticalEntitieService extends AdminService
{
	protected string $modelName = PoliticalEntity::class;
}