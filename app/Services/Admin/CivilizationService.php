<?php

namespace App\Services\Admin;

use App\Models\History\Civilization;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 文明
 *
 * @method Civilization getModel()
 * @method Civilization|\Illuminate\Database\Query\Builder query()
 */
class CivilizationService extends AdminService
{
	protected string $modelName = Civilization::class;
}