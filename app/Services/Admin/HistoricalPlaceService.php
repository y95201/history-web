<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalPlace;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史地点
 *
 * @method HistoricalPlace getModel()
 * @method HistoricalPlace|\Illuminate\Database\Query\Builder query()
 */
class HistoricalPlaceService extends AdminService
{
	protected string $modelName = HistoricalPlace::class;
}