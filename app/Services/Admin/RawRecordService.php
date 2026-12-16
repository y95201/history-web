<?php

namespace App\Services\Admin;

use App\Models\Data\RawRecord;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 原始记录 
 *
 * @method RawRecord getModel()
 * @method RawRecord|\Illuminate\Database\Query\Builder query()
 */
class RawRecordService extends AdminService
{
	protected string $modelName = RawRecord::class;
}