<?php

namespace App\Services\Admin;

use App\Models\Data\CoverageSnapshot;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 覆盖率快照
 *
 * @method CoverageSnapshot getModel()
 * @method CoverageSnapshot|\Illuminate\Database\Query\Builder query()
 */
class CoverageSnapshotService extends AdminService
{
	protected string $modelName = CoverageSnapshot::class;
}