<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalRoute;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史路线
 *
 * @method HistoricalRoute getModel()
 * @method HistoricalRoute|\Illuminate\Database\Query\Builder query()
 */
class HistoricalRouteService extends AdminService
{
	protected string $modelName = HistoricalRoute::class;
}