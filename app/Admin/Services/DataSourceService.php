<?php

namespace App\Admin\Services;

use App\Models\Data\DataSource;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method DataSource getModel()
 * @method DataSource|Builder query()
 */
class DataSourceService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = DataSource::class;
    }

    public function searchable($query)
    {
        $query->when(request('name'), fn ($q, $v) => $q->where('name', 'like', "%{$v}%"));
        $query->when(request('status'), fn ($q, $v) => $q->where('status', $v));
    }
}
