<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalScene;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史场景
 *
 * @method HistoricalScene getModel()
 * @method HistoricalScene|\Illuminate\Database\Query\Builder query()
 */
class HistoricalSceneService extends AdminService
{
	protected string $modelName = HistoricalScene::class;
}