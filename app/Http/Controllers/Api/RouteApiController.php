<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalRoute;
use App\Models\History\HistoricalRouteStop;
use App\Models\History\KnowledgeRelation;
use App\Support\KnowledgeTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 历史路线 API（列表 / 详情 / 节点 / 人物）
 */
class RouteApiController extends Controller
{
    /**
     * 路线列表
     * GET /api/history/routes?year=&type=&person_id=&confidence_level=&q=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $query = HistoricalRoute::query()->active()
            ->with(['startPlace', 'endPlace', 'civilization', 'politicalEntity', 'sourceReference']);

        if ($request->filled('year')) {
            $query->effectiveAt((int) $request->input('year'));
        }
        if ($request->filled('type') && isset(HistoricalRoute::ROUTE_TYPES[$request->input('type')])) {
            $query->where('route_type', $request->input('type'));
        }
        if ($request->filled('confidence_level')) {
            $query->where('confidence_level', $request->input('confidence_level'));
        }
        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where('name', 'like', "%{$q}%");
        }
        if ($request->filled('person_id')) {
            $personId = (int) $request->input('person_id');
            $routeIds = $this->routeIdsForPerson($personId);
            $query->whereIn('id', $routeIds ?: [0]);
        }
        if ($request->filled('region')) {
            $region = $request->input('region');
            // 地区过滤：路线名称、起终点或任一节点的历史区域/现代位置包含该关键字
            $query->where(function ($q) use ($region) {
                $like = "%{$region}%";
                $q->where('name', 'like', $like)
                    ->orWhereHas('startPlace', fn ($p) => $p->where('historical_region', 'like', $like)->orWhere('modern_location', 'like', $like))
                    ->orWhereHas('endPlace', fn ($p) => $p->where('historical_region', 'like', $like)->orWhere('modern_location', 'like', $like))
                    ->orWhereHas('stops.place', fn ($p) => $p->where('historical_region', 'like', $like)->orWhere('modern_location', 'like', $like));
            });
        }

        $query->orderBy('start_year');

        // 分页：传入 per_page 时返回分页结构；否则返回数组（前端一次取全量用于时间过滤）
        if ($request->filled('per_page')) {
            $perPage = max(1, min(200, (int) $request->input('per_page')));
            $paginator = $query->paginate($perPage);
            $paginator->getCollection()->load(['stops' => fn ($q) => $q->where('status', 1)->orderBy('sequence')]);

            return $this->success([
                'data' => $paginator->getCollection()->map(fn (HistoricalRoute $r) => $r->toApiArray(true))->values(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ]);
        }

        $routes = $query->get();
        // 预加载节点，避免 N+1
        $routes->load(['stops' => fn ($q) => $q->where('status', 1)->orderBy('sequence')]);

        return $this->success(
            $routes->map(fn (HistoricalRoute $r) => $r->toApiArray(true))->values(),
        );
    }

    /** 路线详情（含节点、相关人物、相关事件） */
    public function show(int $id): JsonResponse
    {
        $route = HistoricalRoute::query()->active()
            ->with(['startPlace', 'endPlace', 'civilization', 'politicalEntity', 'sourceReference', 'stops.place'])
            ->find($id);
        if (!$route) {
            return $this->error('路线不存在', 404, 404);
        }

        $data = $route->toApiArray(true);
        $data['people'] = $this->peopleForRoute($route);
        $data['events'] = $this->entitiesForRoute($route, 'event');

        return $this->success($data);
    }

    /** 路线节点 */
    public function stops(int $id): JsonResponse
    {
        $route = HistoricalRoute::query()->active()->find($id);
        if (!$route) {
            return $this->error('路线不存在', 404, 404);
        }
        $stops = HistoricalRouteStop::query()
            ->where('route_id', $id)->where('status', 1)
            ->with('place')->orderBy('sequence')->get()
            ->map(fn (HistoricalRouteStop $s) => $s->toApiArray());

        return $this->success($stops);
    }

    /** 路线相关人物 */
    public function people(int $id): JsonResponse
    {
        $route = HistoricalRoute::query()->active()->find($id);
        if (!$route) {
            return $this->error('路线不存在', 404, 404);
        }
        return $this->success($this->peopleForRoute($route));
    }

    /** 某人物相关的路线 */
    public function personRoutes(int $personId): JsonResponse
    {
        if (!HistoricalPerson::query()->whereKey($personId)->exists()) {
            return $this->error('人物不存在', 404, 404);
        }
        $ids = $this->routeIdsForPerson($personId);
        $routes = HistoricalRoute::query()->active()
            ->whereIn('id', $ids ?: [0])
            ->with(['stops' => fn ($q) => $q->where('status', 1)->orderBy('sequence')])
            ->orderBy('start_year')->get();

        return $this->success(
            $routes->map(fn (HistoricalRoute $r) => $r->toApiArray(true))->values(),
        );
    }

    // ==================== 内部 ====================

    /** 通过知识关系求人物相关路线 ID（双向） */
    private function routeIdsForPerson(int $personId): array
    {
        $out = KnowledgeRelation::query()->active()
            ->where('source_type', 'person')->where('source_id', $personId)
            ->where('target_type', 'route')->pluck('target_id')->all();
        $in = KnowledgeRelation::query()->active()
            ->where('target_type', 'person')->where('target_id', $personId)
            ->where('source_type', 'route')->pluck('source_id')->all();

        return array_values(array_unique(array_merge($out, $in)));
    }

    /** 与路线相关的人物（双向关系），批量查询 */
    private function peopleForRoute(HistoricalRoute $route): array
    {
        $personIds = KnowledgeRelation::query()->active()
            ->where(fn ($q) => $q
                ->where(fn ($q2) => $q2->where('source_type', 'route')->where('source_id', $route->id)->where('target_type', 'person'))
                ->orWhere(fn ($q2) => $q2->where('target_type', 'route')->where('target_id', $route->id)->where('source_type', 'person')))
            ->get()
            ->map(fn ($r) => $r->source_type === 'person' ? $r->source_id : $r->target_id)
            ->unique()->values()->all();

        if (empty($personIds)) {
            return [];
        }

        return HistoricalPerson::query()->whereIn('id', $personIds)->get()
            ->map(fn (HistoricalPerson $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'summary' => $p->summary,
                'birth_year' => $p->birth_year,
                'death_year' => $p->death_year,
                'type' => 'person',
                'type_label' => KnowledgeTypes::entityLabel('person'),
            ])->values()->all();
    }

    /** 与路线相关的某类型实体（通过知识关系） */
    private function entitiesForRoute(HistoricalRoute $route, string $targetType): array
    {
        $class = KnowledgeTypes::ENTITY_MODELS[$targetType] ?? null;
        if (!$class) {
            return [];
        }
        $ids = KnowledgeRelation::query()->active()
            ->where('source_type', 'route')->where('source_id', $route->id)
            ->where('target_type', $targetType)->pluck('target_id')->all();

        if (empty($ids)) {
            return [];
        }

        return $class::query()->whereIn('id', $ids)->get()->map(function ($m) use ($targetType) {
            return [
                'id' => $m->id,
                'name' => $m->title ?? $m->name,
                'type' => $targetType,
                'type_label' => KnowledgeTypes::entityLabel($targetType),
            ];
        })->values()->all();
    }
}
