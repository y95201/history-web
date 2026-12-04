<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalPlace;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method HistoricalPlace getModel()
 * @method HistoricalPlace|Builder query()
 */
class HistoricalPlaceService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalPlace::class;
    }

    public function searchable($query)
    {
        $name = request('name');
        $query->when($name, fn ($q) => $q->where('name', 'like', "%{$name}%"));
        $query->with(['civilization']);
    }
}
