<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史区域（带时间版本 + GeoJSON 边界）
 *
 * 一个政权/文明在不同历史时期可以有多条记录（疆域变化时新建一条而非覆盖）。
 * geometry 字段存 GeoJSON Polygon/MultiPolygon 文本，由前端解析渲染。
 */
class HistoricalRegion extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'region_type',
        'civilization_id',
        'political_entity_id',
        'region_id',
        'start_year',
        'end_year',
        'start_precision',
        'end_precision',
        'geometry',
        'geometry_type',
        'control_status',
        'confidence_level',
        'source_reference',
        'notes',
        'display_color',
        'display_opacity',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'start_year' => 'integer',
        'end_year' => 'integer',
        'display_opacity' => 'float',
    ];

    // 关联
    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class);
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class);
    }

    // ============ 时间范围查询 ============

    /** 查询在指定年份有效的区域（start_year <= year <= end_year） */
    public function scopeEffectiveAt($query, int $year)
    {
        return $query->where('start_year', '<=', $year)->where('end_year', '>=', $year);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    // ============ 序列化 ============

    /** 序列化为前端友好的格式 */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'region_type' => $this->region_type,
            'start_year' => $this->start_year,
            'end_year' => $this->end_year,
            'start_precision' => $this->start_precision,
            'end_precision' => $this->end_precision,
            'control_status' => $this->control_status,
            'confidence_level' => $this->confidence_level,
            'source_reference' => $this->source_reference,
            'notes' => $this->notes,
            'display_color' => $this->display_color,
            'display_opacity' => $this->display_opacity ?? 0.35,
            'geometry' => $this->geometry ? json_decode($this->geometry, true) : null,
            'geometry_type' => $this->geometry_type,
            'civilization' => $this->civilization?->only(['id', 'name']),
            'political_entity' => $this->politicalEntity?->only(['id', 'name', 'type']),
        ];
    }
}
