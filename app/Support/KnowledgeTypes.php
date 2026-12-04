<?php

namespace App\Support;

/**
 * 知识关系系统的实体类型与关系类型字典（单一数据源）
 *
 * 所有类型校验、展示标签、反向关系映射都从这里读取，
 * 禁止在控制器或前端各自硬编码一套。
 */
class KnowledgeTypes
{
    /** 合法实体类型 → 中文标签 */
    public const ENTITY_TYPES = [
        'person' => '人物',
        'place' => '地点',
        'work' => '作品',
        'event' => '事件',
        'civilization' => '文明',
        'political_entity' => '政权',
        'region' => '历史区域',
        'route' => '历史路线',
    ];

    /** 实体类型 → 对应的 Eloquent 模型类 */
    public const ENTITY_MODELS = [
        'person' => \App\Models\History\HistoricalPerson::class,
        'place' => \App\Models\History\HistoricalPlace::class,
        'work' => \App\Models\History\HistoricalWork::class,
        'event' => \App\Models\History\HistoricalEvent::class,
        'civilization' => \App\Models\History\Civilization::class,
        'political_entity' => \App\Models\History\PoliticalEntity::class,
        'region' => \App\Models\History\HistoricalRegion::class,
        'route' => \App\Models\History\HistoricalRoute::class,
    ];

    /** 实体类型 → 详情页路由前缀 */
    public const ENTITY_ROUTES = [
        'person' => '/person',
        'place' => '/place',
        'work' => '/work',
        'event' => '/event',
        'route' => '/route',
    ];

    /** 关系类型 → 中文标签（正向） */
    public const RELATION_TYPES = [
        // 人物
        'participated_in' => '参与事件',
        'born_in' => '出生于',
        'died_in' => '逝世于',
        'lived_in' => '居住于',
        'active_in' => '活动于',
        'created' => '创作',
        'collaborated_with' => '合作',
        'related_to' => '相关',
        'contemporary_of' => '同时代',
        // 作品
        'inspired_by' => '受启发于',
        'located_at' => '收藏/展示于',
        // 地点/事件
        'occurred_at' => '发生于',
        'capital_of' => '都城属于',
        'birthplace_of' => '为出生地',
        'associated_with' => '关联',
        'involved_person' => '涉及人物',
        'involved_political_entity' => '涉及政权',
        'related_event' => '相关事件',
        // 通用
        'belongs_to_civilization' => '属于文明',
        'belongs_to_political_entity' => '属于政权',
        // 路线
        'related_route' => '相关路线',
        'route_person' => '路线参与者',
        'route_event' => '相关事件',
        'route_civilization' => '相关文明',
    ];

    /**
     * 反向关系字典：正向关系 → [反向关系, 反向标签]
     * 用于查询「谁指向我」时把关系语义翻转成自然语言。
     */
    public const INVERSE = [
        'participated_in' => ['involved_person', '被参与'],
        'born_in' => ['birthplace_of', '出生地'],
        'died_in' => ['associated_with', '逝于世'],
        'lived_in' => ['associated_with', '有人居住'],
        'active_in' => ['associated_with', '有人活动'],
        'created' => ['created_by', '创作者'],
        'created_by' => ['created', '创作'],
        'collaborated_with' => ['collaborated_with', '合作'],
        'related_to' => ['related_to', '相关'],
        'contemporary_of' => ['contemporary_of', '同时代'],
        'inspired_by' => ['associated_with', '启发了'],
        'located_at' => ['associated_with', '收藏有'],
        'occurred_at' => ['associated_with', '相关地点'],
        'capital_of' => ['associated_with', '都城'],
        'birthplace_of' => ['born_in', '出生于'],
        'associated_with' => ['associated_with', '关联'],
        'involved_person' => ['participated_in', '参与'],
        'involved_political_entity' => ['associated_with', '涉及'],
        'related_event' => ['related_event', '相关事件'],
        'belongs_to_civilization' => ['associated_with', '包含'],
        'belongs_to_political_entity' => ['associated_with', '包含'],
        'related_route' => ['related_route', '相关路线'],
        'route_person' => ['related_route', '参与路线'],
        'route_event' => ['related_route', '路线相关事件'],
        'route_civilization' => ['related_route', '路线相关文明'],
    ];

    /** 可信度 → 中文标签 */
    public const CONFIDENCE = [
        'verified' => '已核实',
        'probable' => '较可信',
        'disputed' => '存在争议',
        'uncertain' => '不确定',
    ];

    public static function isValidEntityType(?string $type): bool
    {
        return $type !== null && isset(self::ENTITY_TYPES[$type]);
    }

    public static function isValidRelationType(?string $type): bool
    {
        return $type !== null && isset(self::RELATION_TYPES[$type]);
    }

    public static function entityLabel(?string $type): string
    {
        return self::ENTITY_TYPES[$type] ?? (string) $type;
    }

    public static function relationLabel(string $type): string
    {
        return self::RELATION_TYPES[$type] ?? $type;
    }
}
