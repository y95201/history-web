<?php

namespace App\Models\History;

use App\Support\KnowledgeTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * 统一知识关系（人物/地点/作品/事件/文明/政权 之间的任意关联）
 *
 * 存储约定：每条关系只存一行（单一权威方向）。
 * 查询「我指向别人」用 source_*，查询「别人指向我」时把 relation_type 翻转为 INVERSE。
 */
class KnowledgeRelation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'source_type',
        'source_id',
        'target_type',
        'target_id',
        'relation_type',
        'description',
        'start_year',
        'end_year',
        'time_precision',
        'confidence_level',
        'source_reference_id',
        'source_note',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'start_year' => 'integer',
        'end_year' => 'integer',
        'status' => 'integer',
    ];

    /** 后台表单使用的合成字段（"person:1" 形式），避免直接暴露两张表的主键 */
    protected $appends = ['source_entity', 'target_entity'];

    public function getSourceEntityAttribute(): ?string
    {
        return $this->source_type ? $this->source_type . ':' . $this->source_id : null;
    }

    public function setSourceEntityAttribute(?string $value): void
    {
        if (!$value) return;
        [$type, $id] = array_pad(explode(':', $value, 2), 2, null);
        $this->attributes['source_type'] = $type;
        $this->attributes['source_id'] = (int) $id;
    }

    public function getTargetEntityAttribute(): ?string
    {
        return $this->target_type ? $this->target_type . ':' . $this->target_id : null;
    }

    public function setTargetEntityAttribute(?string $value): void
    {
        if (!$value) return;
        [$type, $id] = array_pad(explode(':', $value, 2), 2, null);
        $this->attributes['target_type'] = $type;
        $this->attributes['target_id'] = (int) $id;
    }

    protected static function booted(): void
    {
        // 写入前校验类型，阻止任意表名注入 / 非法关系类型
        static::saving(function (KnowledgeRelation $relation) {
            if (!KnowledgeTypes::isValidEntityType($relation->source_type)) {
                throw new InvalidArgumentException("非法 source_type: {$relation->source_type}");
            }
            if (!KnowledgeTypes::isValidEntityType($relation->target_type)) {
                throw new InvalidArgumentException("非法 target_type: {$relation->target_type}");
            }
            if (!KnowledgeTypes::isValidRelationType($relation->relation_type)) {
                throw new InvalidArgumentException("非法 relation_type: {$relation->relation_type}");
            }
            if ($relation->start_year !== null && $relation->end_year !== null
                && $relation->start_year > $relation->end_year) {
                throw new InvalidArgumentException('关系起始年份不能晚于结束年份');
            }

            // 实体会话校验：关联的实体必须真实存在
            foreach ([[$relation->source_type, $relation->source_id], [$relation->target_type, $relation->target_id]] as [$t, $i]) {
                $class = KnowledgeTypes::ENTITY_MODELS[$t] ?? null;
                if (!$class || !$class::query()->whereKey($i)->exists()) {
                    throw new InvalidArgumentException("关联实体不存在：{$t}#{$i}");
                }
            }

            // 重复关系校验
            $dup = static::query()
                ->where('source_type', $relation->source_type)
                ->where('source_id', $relation->source_id)
                ->where('relation_type', $relation->relation_type)
                ->where('target_type', $relation->target_type)
                ->where('target_id', $relation->target_id)
                ->when($relation->exists, fn ($q) => $q->whereKeyNot($relation->getKey()))
                ->exists();
            if ($dup) {
                throw new InvalidArgumentException('该关系已存在，请勿重复添加');
            }
        });
    }

    public function sourceReference(): BelongsTo
    {
        return $this->belongsTo(SourceReference::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /**
     * 在指定年份有效的关系。
     * 规则：无时间范围 → 视为长期有效；有时间范围 → year 落在区间内。
     */
    public function scopeEffectiveAt($query, int $year)
    {
        return $query->where(function ($q) use ($year) {
            $q->where(function ($q2) {
                $q2->whereNull('start_year')->whereNull('end_year');
            })->orWhere(function ($q2) use ($year) {
                $q2->where('start_year', '<=', $year)
                    ->where(function ($q3) use ($year) {
                        $q3->whereNull('end_year')->orWhere('end_year', '>=', $year);
                    });
            });
        });
    }

    /**
     * 查找与某实体直接相连的所有关系（双向）。
     *
     * @return \Illuminate\Support\Collection<int, array{relation: KnowledgeRelation, direction: string, other_type: string, other_id: int}>
     */
    public static function forEntity(string $type, int $id)
    {
        $outgoing = static::query()->active()
            ->with('sourceReference')
            ->where('source_type', $type)->where('source_id', $id)
            ->get()
            ->map(fn (self $r) => [
                'relation' => $r,
                'direction' => 'out',
                'other_type' => $r->target_type,
                'other_id' => $r->target_id,
                'label' => KnowledgeTypes::relationLabel($r->relation_type),
            ]);

        $incoming = static::query()->active()
            ->with('sourceReference')
            ->where('target_type', $type)->where('target_id', $id)
            ->get()
            ->map(function (self $r) {
                $inv = KnowledgeTypes::INVERSE[$r->relation_type] ?? [$r->relation_type, $r->relation_type];
                return [
                    'relation' => $r,
                    'direction' => 'in',
                    'other_type' => $r->source_type,
                    'other_id' => $r->source_id,
                    'label' => $inv[1],
                ];
            });

        return $outgoing->concat($incoming);
    }

    /** 序列化为前端展示格式 */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'relation_type' => $this->relation_type,
            'relation_label' => KnowledgeTypes::relationLabel($this->relation_type),
            'description' => $this->description,
            'start_year' => $this->start_year,
            'end_year' => $this->end_year,
            'time_precision' => $this->time_precision,
            'confidence_level' => $this->confidence_level,
            'confidence_label' => KnowledgeTypes::CONFIDENCE[$this->confidence_level] ?? $this->confidence_level,
            'source_note' => $this->source_note,
            'source_reference' => $this->sourceReference?->only(['id', 'title', 'author', 'url', 'publish_year']),
        ];
    }
}
