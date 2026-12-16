<?php

namespace App\Services\Admin;

use App\Models\Data\ImportRun;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 导入运行日志
 *
 * @method ImportRun getModel()
 * @method ImportRun|\Illuminate\Database\Query\Builder query()
 */
class ImportRunService extends AdminService
{
	protected string $modelName = ImportRun::class;
}