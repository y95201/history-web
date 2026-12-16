<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalPeriod;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史时期
 *
 * @method HistoricalPeriod getModel()
 * @method HistoricalPeriod|\Illuminate\Database\Query\Builder query()
 */
class HistoricalPeriodService extends AdminService
{
	protected string $modelName = HistoricalPeriod::class;
}