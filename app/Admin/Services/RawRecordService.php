<?php

namespace App\Admin\Services;

use App\Models\Data\RawRecord;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method RawRecord getModel()
 * @method RawRecord|Builder query()
 */
class RawRecordService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = RawRecord::class;
    }

    public function searchable($query)
    {
        $query->with(['dataSource:id,name,key']);
        $query->when(request('external_id'), fn ($q, $v) => $q->where('external_id', 'like', "%{$v}%"));
        $query->when(request('import_status'), fn ($q, $v) => $q->where('import_status', $v));
        $query->when(request('data_source_id'), fn ($q, $v) => $q->where('data_source_id', $v));
    }
}
