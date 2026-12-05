<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Data\DataSource;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPeriod;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalWork;
use App\Models\History\HistoricalRegion;
use App\Models\History\Civilization;
use App\Models\History\PoliticalEntity;
use App\Models\History\Region;
use App\Models\History\SourceReference;
use App\Services\Data\CoverageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 历史探索 API 控制器
 * 提供公开 REST API 供前端 Vue 应用消费
 */
class HistoryApiController extends Controller
{
    // ============ 历史时期 ============

    /** 获取所有历史时期 */
    public function periods(): JsonResponse
    {
        $periods = HistoricalPeriod::query()
            ->active()
            ->orderBy('start_year')
            ->get(['id', 'name', 'name_en', 'start_year', 'end_year', 'description']);

        return $this->success($periods);
    }

    /** 根据年份获取历史时期 */
    public function periodByYear(int $year): JsonResponse
    {
        $period = HistoricalPeriod::query()
            ->active()
            ->where('start_year', '<=', $year)
            ->where('end_year', '>=', $year)
            ->first();

        return $this->success($period);
    }

    // ============ 可用年份 ============

    /** 获取系统中存在事件的年份列表 */
    public function availableYears(): JsonResponse
    {
        $years = HistoricalEvent::query()
            ->active()
            ->pluck('start_year')
            ->unique()
            ->sort()
            ->values()
            ->toArray();

        return $this->success($years);
    }

    // ============ 历史事件 ============

    /**
     * 获取历史事件列表（支持按年份、地区、时期筛选）
     */
    public function events(Request $request): JsonResponse
    {
        $query = HistoricalEvent::query()
            ->active()
            ->with(['period:id,name', 'politicalEntity:id,name']);

        // 按年份筛选：事件在该年发生，或时间范围覆盖该年
        if ($year = $request->input('year')) {
            $query->where(function ($q) use ($year) {
                $q->where('start_year', $year)
                  ->orWhere(function ($span) use ($year) {
                      $span->where('start_year', '<', $year)
                           ->whereNotNull('end_year')
                           ->where('end_year', '>=', $year);
                  });
            });
        }

        // 时间范围筛选（与查询区间有交集）
        if ($fromYear = $request->input('from_year')) {
            $query->where(function ($q) use ($fromYear) {
                $q->whereNull('end_year')->where('start_year', '>=', $fromYear)
                  ->orWhere('end_year', '>=', $fromYear);
            });
        }
        if ($toYear = $request->input('to_year')) {
            $query->where('start_year', '<=', $toYear);
        }

        // 按事件类型筛选
        if ($type = $request->input('type')) {
            $query->where('event_type', $type);
        }

        // 按政权筛选
        if ($entityId = $request->input('entity')) {
            $query->where('political_entity_id', $entityId);
        }

        // 精确年份筛选
        if ($exactYear = $request->input('start_year')) {
            $query->where('start_year', $exactYear);
        }

        // 按时期筛选
        if ($periodId = $request->input('period')) {
            $query->where('period_id', $periodId);
        }

        // 按地区筛选
        if ($regionId = $request->input('region')) {
            $query->whereHas('regions', fn($q) => $q->where('regions.id', $regionId));
        }

        // 搜索
        if ($keyword = $request->input('q')) {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                  ->orWhere('summary', 'like', "%{$keyword}%")
                  ->orWhere('location_name', 'like', "%{$keyword}%");
            });
        }

        // 只返回有坐标的事件
        if ($request->boolean('with_coords')) {
            $query->whereNotNull('latitude')->whereNotNull('longitude');
        }

        // 排序
        $sort = $request->input('sort', 'start_year');
        $direction = $request->input('direction', 'asc');
        $query->orderBy($sort, $direction);

        // 分页
        $pageSize = min($request->input('per_page', 50), 200);
        $events = $query->paginate($pageSize);

        return $this->success($events);
    }

    /** 获取事件详情 */
    public function eventDetail(int $id): JsonResponse
    {
        $event = HistoricalEvent::query()
            ->with([
                'period:id,name',
                'politicalEntity:id,name,type',
                'people:id,name,category',
                'regions:id,name',
                'place:id,name',
            ])
            ->find($id);

        if (!$event) {
            return $this->error('事件不存在', 404, 404);
        }

        // 增加浏览量
        $event->incrementViewCount();

        $this->attachSources($event, 'event');

        return $this->success($event);
    }

    // ============ 地区 ============

    /** 获取所有地区 */
    public function regions(): JsonResponse
    {
        $regions = Region::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'name_en', 'latitude', 'longitude', 'description']);

        return $this->success($regions);
    }

    /** 获取地区详情 */
    public function regionDetail(int $id): JsonResponse
    {
        $region = Region::query()->with('events:id,title,start_year')->find($id);

        if (!$region) {
            return $this->error('地区不存在', 404, 404);
        }

        return $this->success($region);
    }

    // ============ 历史人物 ============

    /** 获取人物列表 */
    public function people(Request $request): JsonResponse
    {
        $query = HistoricalPerson::query()
            ->active()
            ->with(['civilization:id,name']);

        if ($keyword = $request->input('q')) {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('summary', 'like', "%{$keyword}%");
            });
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        $people = $query->orderBy('birth_year')->paginate(30);

        return $this->success($people);
    }

    /** 获取人物详情 */
    public function personDetail(int $id): JsonResponse
    {
        $person = HistoricalPerson::query()
            ->with([
                'civilization:id,name',
                'events:id,title,start_year',
                'works:id,title,work_type',
            ])
            ->find($id);

        if (!$person) {
            return $this->error('人物不存在', 404, 404);
        }

        $person->incrementViewCount();

        $this->attachSources($person, 'person');

        return $this->success($person);
    }

    // ============ 历史地点 ============

    /** 获取地点详情 */
    public function placeDetail(int $id): JsonResponse
    {
        $place = HistoricalPlace::query()->with(['region:id,name'])->find($id);

        if (!$place) {
            return $this->error('地点不存在', 404, 404);
        }

        return $this->success($place);
    }

    // ============ 历史作品 ============

    /** 获取作品详情 */
    public function workDetail(int $id): JsonResponse
    {
        $work = HistoricalWork::query()
            ->with(['civilization:id,name', 'period:id,name', 'people:id,name'])
            ->find($id);

        if (!$work) {
            return $this->error('作品不存在', 404, 404);
        }

        return $this->success($work);
    }

    // ============ 搜索 ============

    /** 全局搜索 */
    public function search(Request $request): JsonResponse
    {
        $keyword = $request->input('q');
        if (!$keyword || mb_strlen($keyword) < 2) {
            return $this->error('搜索关键词至少 2 个字符');
        }

        $results = [
            'events' => HistoricalEvent::query()
                ->active()
                ->where('title', 'like', "%{$keyword}%")
                ->orWhere('summary', 'like', "%{$keyword}%")
                ->limit(10)
                ->get(['id', 'title', 'start_year', 'location_name']),
            'people' => HistoricalPerson::query()
                ->active()
                ->where('name', 'like', "%{$keyword}%")
                ->orWhere('summary', 'like', "%{$keyword}%")
                ->limit(10)
                ->get(['id', 'name', 'birth_year', 'category']),
            'regions' => Region::query()
                ->active()
                ->where('name', 'like', "%{$keyword}%")
                ->limit(10)
                ->get(['id', 'name', 'latitude', 'longitude']),
        ];

        return $this->success($results);
    }

    // ============ 关联查询 ============

    /** 获取事件的关联内容 */
    public function eventRelations(int $id): JsonResponse
    {
        $event = HistoricalEvent::query()->find($id);
        if (!$event) {
            return $this->error('事件不存在', 404, 404);
        }

        return $this->success([
            'people' => $event->people()->get(['historical_people.id', 'name', 'category']),
            'regions' => $event->regions()->get(['regions.id', 'name']),
            'scenes' => $event->scenes()->get(['historical_scenes.id', 'name']),
        ]);
    }

    /** 获取人物的关联内容 */
    public function personRelations(int $id): JsonResponse
    {
        $person = HistoricalPerson::query()->find($id);
        if (!$person) {
            return $this->error('人物不存在', 404, 404);
        }

        return $this->success([
            'events' => $person->events()->orderBy('start_year')->get(['historical_events.id', 'title', 'start_year']),
            'works' => $person->works()->get(['historical_works.id', 'title', 'work_type']),
        ]);
    }

    // ============ 历史区域 ============

    /**
     * GET /api/history/historical-regions?year=&type=
     *
     * 支持按年份过滤：只返回 start_year <= year <= end_year 的区域
     * 支持按 region_type 过滤
     */
    public function historicalRegions(Request $request): JsonResponse
    {
        $query = HistoricalRegion::query()->active()
            ->with(['civilization:id,name', 'politicalEntity:id,name,type']);

        if ($year = $request->integer('year')) {
            $query->where('start_year', '<=', $year)->where('end_year', '>=', $year);
        }
        if ($type = $request->input('type')) {
            $query->where('region_type', $type);
        }

        $regions = $query->orderBy('start_year')->get();

        return $this->success($regions->map->toApiArray()->values()->all());
    }

    public function historicalRegionDetail(int $id): JsonResponse
    {
        $region = HistoricalRegion::query()->with(['civilization', 'politicalEntity'])->find($id);
        if (!$region) return $this->error('历史区域不存在', 404, 404);
        return $this->success($region->toApiArray());
    }

    // ============ 文明 ============

    public function civilizations(): JsonResponse
    {
        return $this->success(
            Civilization::query()->where('status', 1)->orderBy('sort_order')->get(['id', 'name', 'name_en', 'description', 'start_year', 'end_year']),
        );
    }

    public function civilizationDetail(int $id): JsonResponse
    {
        $civ = Civilization::query()->find($id);
        if (!$civ) return $this->error('文明不存在', 404, 404);
        return $this->success($civ);
    }

    // ============ 政权 ============

    public function politicalEntities(): JsonResponse
    {
        return $this->success(
            PoliticalEntity::query()
                ->where('status', 1)
                ->with(['civilization:id,name'])
                ->orderBy('sort_order')
                ->get(['id', 'name', 'name_en', 'type', 'civilization_id', 'start_year', 'end_year']),
        );
    }

    public function politicalEntityDetail(int $id): JsonResponse
    {
        $entity = PoliticalEntity::query()->with(['civilization'])->find($id);
        if (!$entity) return $this->error('政权不存在', 404, 404);
        $this->attachSources($entity, 'political_entity');
        return $this->success($entity);
    }

    // ============ 数据源与覆盖率 ============

    /** 数据源目录与接入状态 */
    public function dataSources(): JsonResponse
    {
        return $this->success(
            DataSource::query()->orderBy('id')->get([
                'id', 'key', 'name', 'institution', 'homepage_url', 'api_url',
                'data_description', 'time_coverage', 'geo_coverage', 'update_frequency',
                'data_format', 'access_method', 'license', 'license_url',
                'commercial_use_allowed', 'attribution_required', 'status',
                'last_synced_at', 'notes',
            ])
        );
    }

    /** 覆盖率：?year=1900 返回单年，否则返回 1800—2026 全局报告 */
    public function coverage(Request $request, CoverageService $coverage): JsonResponse
    {
        if ($request->filled('year')) {
            $year = (int) $request->input('year');
            if ($year < CoverageService::START_YEAR || $year > CoverageService::END_YEAR) {
                return $this->error('年份超出 1800—2026 范围');
            }

            return $this->success($coverage->yearMetrics($year));
        }

        return $this->success($coverage->globalReport());
    }

    /** 按年份返回多维度历史数据，而不是单一事件列表 */
    public function explore(Request $request, CoverageService $coverage): JsonResponse
    {
        $year = (int) $request->input('year', 1900);
        if ($year < CoverageService::START_YEAR || $year > CoverageService::END_YEAR) {
            return $this->error('年份超出 1800—2026 范围');
        }

        $eventQuery = HistoricalEvent::query()
            ->where('status', 1)
            ->where(function ($q) use ($year) {
                $q->where('start_year', $year)
                  ->orWhere(function ($s) use ($year) {
                      $s->where('start_year', '<', $year)
                        ->whereNotNull('end_year')->where('end_year', '>=', $year);
                  });
            });

        $eventIds = (clone $eventQuery)->pluck('id');

        $events = (clone $eventQuery)
            ->with(['period:id,name', 'politicalEntity:id,name'])
            ->orderByDesc('importance')->orderBy('start_month')->orderBy('start_day')
            ->limit((int) min($request->input('event_limit', 50), 200))
            ->get(['id', 'title', 'event_type', 'start_year', 'start_month', 'start_day', 'end_year',
                   'location_name', 'latitude', 'longitude', 'importance', 'confidence_level',
                   'summary', 'period_id', 'political_entity_id']);

        $people = HistoricalPerson::query()
            ->where('status', 1)
            ->where('birth_year', '<=', $year)
            ->where(fn ($q) => $q->whereNull('death_year')->orWhere('death_year', '>=', $year))
            ->orderByDesc('importance')
            ->limit(30)
            ->get(['id', 'name', 'name_en', 'birth_year', 'death_year', 'category', 'occupation', 'summary']);

        $entities = PoliticalEntity::query()
            ->where('status', 1)
            ->where('start_year', '<=', $year)
            ->where(fn ($q) => $q->whereNull('end_year')->orWhere('end_year', '>=', $year))
            ->orderBy('start_year')
            ->limit(30)
            ->get(['id', 'name', 'name_en', 'type', 'start_year', 'end_year', 'capital']);

        $works = HistoricalWork::query()
            ->where('status', 1)
            ->where(function ($q) use ($year) {
                $q->where('created_year', $year)
                  ->orWhere(function ($s) use ($year) {
                      $s->where('creation_start_year', '<=', $year)
                        ->whereNotNull('creation_end_year')->where('creation_end_year', '>=', $year);
                  });
            })
            ->limit(20)
            ->get(['id', 'title', 'work_type', 'created_year', 'creator_display']);

        $routes = \App\Models\History\HistoricalRoute::query()
            ->where('status', 1)
            ->where(fn ($q) => $q->whereNull('start_year')->orWhere('start_year', '<=', $year))
            ->where(fn ($q) => $q->whereNull('end_year')->orWhere('end_year', '>=', $year))
            ->limit(10)
            ->get(['id', 'name', 'route_type', 'start_year', 'end_year']);

        $regions = DB::table('event_regions as er')
            ->join('regions as r', 'r.id', '=', 'er.region_id')
            ->whereIn('er.event_id', $eventIds)
            ->selectRaw('r.id, r.name, COUNT(*) as events')
            ->groupBy('r.id', 'r.name')->orderByDesc('events')->get();

        $byType = (clone $eventQuery)
            ->selectRaw('COALESCE(event_type, "unknown") as type, COUNT(*) as count')
            ->groupBy('type')->orderByDesc('count')->get();

        return $this->success([
            'year' => $year,
            'summary' => [
                'events' => $eventIds->count(),
                'event_types' => $byType,
                'regions' => $regions,
                'people_alive' => $people->count(),
                'entities_active' => $entities->count(),
                'works' => $works->count(),
                'routes' => $routes->count(),
            ],
            'events' => $events,
            'people' => $people,
            'political_entities' => $entities,
            'works' => $works,
            'routes' => $routes,
            'coverage' => $coverage->yearMetrics($year),
        ]);
    }

    /** 读取实体关联的来源（entity_sources 中间表） */
    private function attachSources($model, string $type): void
    {
        $sources = SourceReference::query()
            ->join('entity_sources', 'entity_sources.source_reference_id', '=', 'source_references.id')
            ->where('entity_sources.entity_type', $type)
            ->where('entity_sources.entity_id', $model->id)
            ->get([
                'source_references.id',
                'source_references.title',
                'source_references.author',
                'source_references.publisher',
                'source_references.publish_year',
                'source_references.source_type',
                'source_references.url',
                'source_references.access_notes',
            ]);

        $model->setAttribute('sources', $sources);
    }
}
