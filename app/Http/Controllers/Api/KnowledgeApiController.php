<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalWork;
use App\Models\History\KnowledgeRelation;
use App\Support\KnowledgeTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 知识关系 / 知识图谱 API
 *
 * 职责边界：只处理实体关系与图谱查询，不包含事件、区域等具体业务查询，
 * 避免单控制器膨胀。
 */
class KnowledgeApiController extends Controller
{
    /** 字典：实体类型、关系类型、可信度（前端图例与筛选使用） */
    public function meta(): JsonResponse
    {
        return $this->success([
            'entity_types' => KnowledgeTypes::ENTITY_TYPES,
            'relation_types' => KnowledgeTypes::RELATION_TYPES,
            'confidence_levels' => KnowledgeTypes::CONFIDENCE,
            'entity_routes' => KnowledgeTypes::ENTITY_ROUTES,
        ]);
    }

    /**
     * 实体详情 + 直接关系（按实体类型分组）
     * GET /api/knowledge/entity/{type}/{id}?year=
     */
    public function entity(string $type, int $id, Request $request): JsonResponse
    {
        if (!KnowledgeTypes::isValidEntityType($type)) {
            return $this->error('非法实体类型', 422, 422);
        }

        $model = $this->findEntity($type, $id);
        if (!$model) {
            return $this->error('实体不存在', 404, 404);
        }

        $year = $request->filled('year') ? (int) $request->input('year') : null;
        $relations = $this->collectRelations($type, $id, $year);

        return $this->success([
            'entity_type' => $type,
            'entity_type_label' => KnowledgeTypes::entityLabel($type),
            'entity' => $this->entityToNode($type, $model),
            'relations' => $relations['items'],
            'groups' => $relations['groups'],
            'meta' => [
                'relation_types' => KnowledgeTypes::RELATION_TYPES,
                'confidence_levels' => KnowledgeTypes::CONFIDENCE,
                'entity_types' => KnowledgeTypes::ENTITY_TYPES,
            ],
        ]);
    }

    /**
     * 知识图谱：中心节点 + 直接邻居（depth=1），可选 depth=2
     * GET /api/knowledge/graph/{type}/{id}?depth=1&limit=30&types=person,place&year=
     */
    public function graph(string $type, int $id, Request $request): JsonResponse
    {
        if (!KnowledgeTypes::isValidEntityType($type)) {
            return $this->error('非法实体类型', 422, 422);
        }
        $model = $this->findEntity($type, $id);
        if (!$model) {
            return $this->error('实体不存在', 404, 404);
        }

        $depth = min(max((int) $request->input('depth', 1), 1), 2);
        $limit = min(max((int) $request->input('limit', 30), 5), 60);
        $year = $request->filled('year') ? (int) $request->input('year') : null;
        $typeFilter = $request->filled('types')
            ? array_values(array_filter(explode(',', (string) $request->input('types')), fn ($t) => KnowledgeTypes::isValidEntityType($t)))
            : null;

        $center = $this->entityToNode($type, $model);
        $nodes = [$center['key'] => $center];
        $edges = [];
        $seenEdge = [];
        $truncated = false;

        // 第一层
        $frontier = [[$type, $id]];
        $addedCount = 0;

        for ($level = 0; $level < $depth; $level++) {
            $nextFrontier = [];
            foreach ($frontier as [$fType, $fId]) {
                $rels = KnowledgeRelation::query()->active()
                    ->with('sourceReference')
                    ->where(function ($q) use ($fType, $fId) {
                        $q->where(fn ($q2) => $q2->where('source_type', $fType)->where('source_id', $fId))
                            ->orWhere(fn ($q2) => $q2->where('target_type', $fType)->where('target_id', $fId));
                    })
                    ->when($year !== null, fn ($q) => $q->effectiveAt($year))
                    ->get();

                foreach ($rels as $rel) {
                    $isSource = $rel->source_type === $fType && $rel->source_id == $fId;
                    $otherType = $isSource ? $rel->target_type : $rel->source_type;
                    $otherId = $isSource ? $rel->target_id : $rel->source_id;

                    if ($typeFilter && !in_array($otherType, $typeFilter, true) && !($otherType === $type && $otherId == $id)) {
                        continue;
                    }

                    $edgeKey = $rel->source_type . ':' . $rel->source_id . '>' . $rel->relation_type . '>' . $rel->target_type . ':' . $rel->target_id;
                    if (isset($seenEdge[$edgeKey])) {
                        continue;
                    }
                    if ($addedCount >= $limit) {
                        $truncated = true;
                        break 2;
                    }
                    $seenEdge[$edgeKey] = true;
                    $addedCount++;

                    $otherModel = $this->findEntity($otherType, $otherId);
                    if (!$otherModel) {
                        continue;
                    }

                    $otherKey = $otherType . ':' . $otherId;
                    if (!isset($nodes[$otherKey])) {
                        $nodes[$otherKey] = $this->entityToNode($otherType, $otherModel);
                    }

                    $fromKey = $isSource ? $fType . ':' . $fId : $otherKey;
                    $toKey = $isSource ? $otherKey : $fType . ':' . $fId;

                    $edges[] = [
                        'id' => 'e' . $rel->id,
                        'source' => $fromKey,
                        'target' => $toKey,
                        'relation_type' => $rel->relation_type,
                        'label' => KnowledgeTypes::relationLabel($rel->relation_type),
                        'confidence_level' => $rel->confidence_level,
                        'confidence_label' => KnowledgeTypes::CONFIDENCE[$rel->confidence_level] ?? $rel->confidence_level,
                        'description' => $rel->description,
                        'source_note' => $rel->source_note,
                        'source_reference' => $rel->sourceReference?->only(['id', 'title', 'author', 'url']),
                        'start_year' => $rel->start_year,
                        'end_year' => $rel->end_year,
                    ];

                    if ($level < $depth - 1) {
                        $nextFrontier[$otherKey] = [$otherType, $otherId];
                    }
                }
            }
            $frontier = array_values($nextFrontier);
            if (empty($frontier)) {
                break;
            }
        }

        return $this->success([
            'center' => $center['key'],
            'nodes' => array_values($nodes),
            'edges' => $edges,
            'truncated' => $truncated,
            'meta' => [
                'entity_types' => KnowledgeTypes::ENTITY_TYPES,
                'relation_types' => KnowledgeTypes::RELATION_TYPES,
                'confidence_levels' => KnowledgeTypes::CONFIDENCE,
            ],
        ]);
    }

    /** 原始关系列表（支持类型、年份过滤与分页） */
    public function relations(Request $request): JsonResponse
    {
        $query = KnowledgeRelation::query()->active()->with('sourceReference');

        if ($request->filled('relation_type') && KnowledgeTypes::isValidRelationType($request->input('relation_type'))) {
            $query->where('relation_type', $request->input('relation_type'));
        }
        if ($request->filled('source_type') && KnowledgeTypes::isValidEntityType($request->input('source_type'))) {
            $query->where('source_type', $request->input('source_type'));
        }
        if ($request->filled('year')) {
            $query->effectiveAt((int) $request->input('year'));
        }

        $paginator = $query->orderBy('id')->paginate(min((int) $request->input('per_page', 30), 100));
        $paginator->getCollection()->transform(fn (KnowledgeRelation $r) => $r->toApiArray());

        return $this->success($paginator);
    }

    /** 人物列表（分页） */
    public function people(Request $request): JsonResponse
    {
        $query = HistoricalPerson::query()->active()->with('civilization:id,name');
        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('name_en', 'like', "%{$q}%"));
        }
        return $this->success($query->orderByDesc('importance')->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    /** 地点列表（分页） */
    public function places(Request $request): JsonResponse
    {
        $query = HistoricalPlace::query()->where('status', 1)->with('civilization:id,name');
        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where('name', 'like', "%{$q}%");
        }
        if ($request->filled('place_type')) {
            $query->where('place_type', $request->input('place_type'));
        }
        return $this->success($query->orderBy('id')->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    /** 作品列表（分页） */
    public function works(Request $request): JsonResponse
    {
        $query = HistoricalWork::query()->active()->with('civilization:id,name');
        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where('title', 'like', "%{$q}%");
        }
        if ($request->filled('work_type')) {
            $query->where('work_type', $request->input('work_type'));
        }
        return $this->success($query->orderBy('id')->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    // ==================== 内部方法 ====================

    private function findEntity(string $type, int $id)
    {
        $class = KnowledgeTypes::ENTITY_MODELS[$type] ?? null;
        if (!$class) {
            return null;
        }
        return $class::query()->find($id);
    }

    /** 实体 → 图谱节点 */
    private function entityToNode(string $type, $model): array
    {
        [$name, $summary, $time] = match ($type) {
            'person' => [
                $model->name,
                $model->summary,
                $this->formatRange($model->birth_year, $model->death_year),
            ],
            'place' => [
                $model->name,
                $model->description,
                $this->formatRange($model->start_year ?? $model->founded_year, $model->end_year ?? $model->destroyed_year),
            ],
            'work' => [
                $model->title,
                $model->description,
                $this->formatRange($model->creation_start_year ?? $model->created_year, $model->creation_end_year ?? $model->created_year),
            ],
            'event' => [
                $model->title,
                $model->summary ?? null,
                $this->formatRange($model->start_year, $model->end_year),
            ],
            default => [
                $model->name ?? ($model->title ?? ('#' . $model->id)),
                $model->description ?? null,
                $this->formatRange($model->start_year ?? null, $model->end_year ?? null),
            ],
        };

        $routeBase = KnowledgeTypes::ENTITY_ROUTES[$type] ?? null;

        return [
            'key' => $type . ':' . $model->id,
            'id' => $model->id,
            'type' => $type,
            'type_label' => KnowledgeTypes::entityLabel($type),
            'name' => $name,
            'summary' => $summary,
            'time' => $time,
            'route' => $routeBase ? $routeBase . '/' . $model->id : null,
        ];
    }

    /**
     * 收集某实体的直接关系，并按「对方实体类型」分组。
     * 批量抓取对方实体，避免 N+1。
     */
    private function collectRelations(string $type, int $id, ?int $year): array
    {
        $rows = KnowledgeRelation::forEntity($type, $id);
        if ($year !== null) {
            $rows = $rows->filter(function ($row) use ($year) {
                /** @var KnowledgeRelation $rel */
                $rel = $row['relation'];
                if ($rel->start_year === null && $rel->end_year === null) {
                    return true;
                }
                $startOk = $rel->start_year === null || $rel->start_year <= $year;
                $endOk = $rel->end_year === null || $rel->end_year >= $year;
                return $startOk && $endOk;
            })->values();
        }

        // 按类型批量取实体
        $idsByType = [];
        foreach ($rows as $row) {
            $idsByType[$row['other_type']][] = $row['other_id'];
        }
        $entities = [];
        foreach ($idsByType as $oType => $ids) {
            $class = KnowledgeTypes::ENTITY_MODELS[$oType] ?? null;
            if (!$class) {
                continue;
            }
            foreach ($class::query()->whereIn('id', array_unique($ids))->get() as $m) {
                $entities[$oType][$m->id] = $this->entityToNode($oType, $m);
            }
        }

        $items = [];
        $groups = [];

        foreach ($rows as $row) {
            /** @var KnowledgeRelation $rel */
            $rel = $row['relation'];
            $other = $entities[$row['other_type']][$row['other_id']] ?? null;
            if (!$other) {
                continue;
            }

            $item = [
                'relation_id' => $rel->id,
                'direction' => $row['direction'],
                'relation_type' => $rel->relation_type,
                'relation_label' => $row['label'],
                'confidence_level' => $rel->confidence_level,
                'confidence_label' => KnowledgeTypes::CONFIDENCE[$rel->confidence_level] ?? $rel->confidence_level,
                'description' => $rel->description,
                'source_note' => $rel->source_note,
                'source_reference' => $rel->sourceReference?->only(['id', 'title', 'author', 'url', 'publish_year']),
                'start_year' => $rel->start_year,
                'end_year' => $rel->end_year,
                'time_precision' => $rel->time_precision,
                'other' => $other,
            ];

            $items[] = $item;
            $groups[$row['other_type']]['type'] = $row['other_type'];
            $groups[$row['other_type']]['label'] = KnowledgeTypes::entityLabel($row['other_type']);
            $groups[$row['other_type']]['items'][] = $item;
        }

        return [
            'items' => $items,
            'groups' => array_values($groups),
        ];
    }

    private function formatRange(?int $start, ?int $end): ?string
    {
        $fmt = function (?int $y): ?string {
            if ($y === null) return null;
            return $y < 0 ? '前' . abs($y) : (string) $y;
        };
        $s = $fmt($start);
        $e = $fmt($end);
        if ($s && $e && $start !== $end) return "{$s} — {$e}";
        return $s ?: $e;
    }
}
