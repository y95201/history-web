<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalWork;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method HistoricalWork getModel()
 * @method HistoricalWork|Builder query()
 */
class HistoricalWorkService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalWork::class;
    }

    public function searchable($query)
    {
        $title = request('title');
        $query->when($title, fn ($q) => $q->where('title', 'like', "%{$title}%"));
        $query->with(['civilization']);
    }
}
