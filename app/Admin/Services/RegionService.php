<?php

namespace App\Admin\Services;

use App\Models\History\Region;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method Region getModel()
 * @method Region|Builder query()
 */
class RegionService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = Region::class;
    }

    public function searchable($query)
    {
        $name = request('name');
        $query->when($name, fn($q) => $q->where('name', 'like', "%{$name}%"));
    }
}
