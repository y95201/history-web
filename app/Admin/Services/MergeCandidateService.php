<?php

namespace App\Admin\Services;

use App\Models\Data\MergeCandidate;
use Illuminate\Database\Eloquent\Builder;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * @method MergeCandidate getModel()
 * @method MergeCandidate|Builder query()
 */
class MergeCandidateService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = MergeCandidate::class;
    }

    public function searchable($query)
    {
        $query->when(request('entity_type'), fn ($q, $v) => $q->where('entity_type', $v));
        $query->when(request('status'), fn ($q, $v) => $q->where('status', $v));
    }
}
