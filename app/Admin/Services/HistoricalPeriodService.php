<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalPeriod;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method HistoricalPeriod getModel()
 * @method HistoricalPeriod|Builder query()
 */
class HistoricalPeriodService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalPeriod::class;
    }

    public function searchable($query)
    {
        $name = request('name');
        $query->when($name, fn($q) => $q->where('name', 'like', "%{$name}%"));
    }
}
