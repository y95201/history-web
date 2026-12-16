<?php

namespace App\Services\Admin;

use App\Models\History\Region;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 地理大区
 *
 * @method Region getModel()
 * @method Region|\Illuminate\Database\Query\Builder query()
 */
class RegionService extends AdminService
{
	protected string $modelName = Region::class;
}