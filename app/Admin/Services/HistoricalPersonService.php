<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalPerson;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method HistoricalPerson getModel()
 * @method HistoricalPerson|Builder query()
 */
class HistoricalPersonService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalPerson::class;
    }

    public function searchable($query)
    {
        $name = request('name');
        $query->when($name, fn($q) => $q->where('name', 'like', "%{$name}%"));
        $query->with(['civilization']);
    }
}
