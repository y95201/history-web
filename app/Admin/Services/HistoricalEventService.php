<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalEvent;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method HistoricalEvent getModel()
 * @method HistoricalEvent|Builder query()
 */
class HistoricalEventService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalEvent::class;
    }

    public function searchable($query)
    {
        $title = request('title');
        $year = request('start_year');
        $periodId = request('period_id');

        $query->when($title, fn($q) => $q->where('title', 'like', "%{$title}%"));
        $query->when($year, fn($q) => $q->where('start_year', $year));
        $query->when($periodId, fn($q) => $q->where('period_id', $periodId));

        $query->with(['period', 'politicalEntity']);
    }
}
