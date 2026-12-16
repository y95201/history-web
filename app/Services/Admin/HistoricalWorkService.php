<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalWork;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史作品
 *
 * @method HistoricalWork getModel()
 * @method HistoricalWork|\Illuminate\Database\Query\Builder query()
 */
class HistoricalWorkService extends AdminService
{
	protected string $modelName = HistoricalWork::class;
}