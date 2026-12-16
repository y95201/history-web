<?php

namespace App\Services\Admin;

use App\Models\History\HistoricalPerson;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史人物 
 *
 * @method HistoricalPeople getModel()
 * @method HistoricalPeople|\Illuminate\Database\Query\Builder query()
 */
class HistoricalPeopleService extends AdminService
{
	protected string $modelName = HistoricalPerson::class;
}