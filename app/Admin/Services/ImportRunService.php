<?php

namespace App\Admin\Services;

use App\Models\Data\ImportRun;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method ImportRun getModel()
 * @method ImportRun|Builder query()
 */
class ImportRunService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = ImportRun::class;
    }

    public function searchable($query)
    {
        $query->with(['dataSource:id,name,key']);
        $query->when(request('status'), fn ($q, $v) => $q->where('status', $v));
        $query->when(request('command'), fn ($q, $v) => $q->where('command', 'like', "%{$v}%"));
    }
}
