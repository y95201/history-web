<?php

namespace App\Services\Admin;

use App\Models\History\SourceReference;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 来源引用
 *
 * @method SourceReference getModel()
 * @method SourceReference|\Illuminate\Database\Query\Builder query()
 */
class SourceReferenceService extends AdminService
{
	protected string $modelName = SourceReference::class;
}