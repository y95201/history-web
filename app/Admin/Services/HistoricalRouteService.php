<?php

namespace App\Admin\Services;

use App\Models\History\HistoricalRoute;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Slowlyo\OwlAdmin\Services\AdminService;

/**
 * 历史路线管理
 *
 * @method HistoricalRoute getModel()
 * @method HistoricalRoute|Builder query()
 */
class HistoricalRouteService extends AdminService
{
    public function __construct()
    {
        parent::__construct();
        $this->modelName = HistoricalRoute::class;
    }

    public function searchable($query)
    {
        $name = request('name');
        $type = request('route_type');
        $query->when($name, fn ($q) => $q->where('name', 'like', "%{$name}%"));
        $query->when($type, fn ($q) => $q->where('route_type', $type));
        $query->with(['civilization', 'sourceReference'])
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * 保存前校验：年份逻辑、证据等级与来源、GeoJSON 合法性、别名规整。
     */
    public function saving(&$data, $primaryKey = '')
    {
        // 别名：允许逗号分隔字符串，统一转数组
        if (isset($data['alternative_names']) && is_string($data['alternative_names'])) {
            $names = array_values(array_filter(array_map(
                'trim',
                preg_split('/[,，、]/u', $data['alternative_names']) ?: [],
            )));
            $data['alternative_names'] = $names ?: null;
        }

        // 起止年份逻辑
        if (isset($data['start_year'], $data['end_year'])
            && $data['start_year'] !== null && $data['end_year'] !== null
            && (int) $data['start_year'] > (int) $data['end_year']) {
            throw new InvalidArgumentException('路线起始年份不能晚于结束年份');
        }

        // 证据等级与来源：documented 必须有来源文献
        $existing = $primaryKey ? $this->query()->whereKey($primaryKey)->first() : null;
        $evidence = $data['evidence_level'] ?? $existing?->evidence_level ?? 'documented';
        $sourceId = $data['source_reference_id'] ?? $existing?->source_reference_id;
        if ($evidence === 'documented' && blank($sourceId)) {
            throw new InvalidArgumentException('标记为「有明确史料记录」的路线必须关联来源文献，否则请降级为「据多方史料重建」或更低等级');
        }

        // GeoJSON 路径校验
        if (!empty($data['route_geometry']) && is_string($data['route_geometry'])) {
            $geo = json_decode($data['route_geometry'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException('路线路径不是合法的 GeoJSON');
            }
            if (($geo['type'] ?? null) !== 'LineString' || !is_array($geo['coordinates'] ?? null)) {
                throw new InvalidArgumentException('路线路径必须是 GeoJSON LineString');
            }
        }
    }
}
