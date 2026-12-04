<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalRouteStop;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史路线节点管理
 *
 * @method HistoricalRouteStop getModel()
 * @method HistoricalRouteStop|Builder query()
 */
class HistoricalRouteStopService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalRouteStop::class;
    }

    public function searchable($query)
    {
        $routeId = request('route_id');
        $query->when($routeId, fn ($q) => $q->where('route_id', $routeId));
        $query->with(['route', 'place'])
            ->orderBy('route_id')
            ->orderBy('sequence');
    }

    /**
     * 保存前校验：顺序、坐标范围、时间逻辑。
     */
    public function saving(&$data, $primaryKey = '')
    {
        if (isset($data['sequence']) && (int) $data['sequence'] < 0) {
            throw new InvalidArgumentException('节点顺序不能为负数');
        }

        if (isset($data['latitude']) && $data['latitude'] !== null
            && ((float) $data['latitude'] < -90 || (float) $data['latitude'] > 90)) {
            throw new InvalidArgumentException('纬度必须在 -90 到 90 之间');
        }
        if (isset($data['longitude']) && $data['longitude'] !== null
            && ((float) $data['longitude'] < -180 || (float) $data['longitude'] > 180)) {
            throw new InvalidArgumentException('经度必须在 -180 到 180 之间');
        }

        $existing = $primaryKey ? $this->query()->whereKey($primaryKey)->first() : null;
        $arrival = $data['arrival_year'] ?? $existing?->arrival_year;
        $departure = $data['departure_year'] ?? $existing?->departure_year;
        if ($arrival !== null && $departure !== null && (int) $arrival > (int) $departure) {
            throw new InvalidArgumentException('节点到达年份不能晚于离开年份');
        }
    }
}
