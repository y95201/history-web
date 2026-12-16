<?php

namespace App\Services\Admin;

use App\Models\Data\ExternalEntityMap;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 外部实体映射
 *
 * @method ExternalEntityMap getModel()
 * @method ExternalEntityMap|\Illuminate\Database\Query\Builder query()
 */
class ExternalEntityMapService extends AdminService
{
	protected string $modelName = ExternalEntityMap::class;
}