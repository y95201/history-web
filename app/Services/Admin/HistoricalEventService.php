<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalEvent;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史事件
 *
 * @method HistoricalEvent getModel()
 * @method HistoricalEvent|\Illuminate\Database\Query\Builder query()
 */
class HistoricalEventService extends AdminService
{
	protected string $modelName = HistoricalEvent::class;
}