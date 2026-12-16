<?php

namespace App\Services\Admin;

use App\Models\Data\MergeCandidate;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 待合并实体
 *
 * @method MergeCandidate getModel()
 * @method MergeCandidate|\Illuminate\Database\Query\Builder query()
 */
class MergeCandidateService extends AdminService
{
	protected string $modelName = MergeCandidate::class;
}