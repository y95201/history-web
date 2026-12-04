<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 历史路线节点（按 sequence 排序）
 *
 * 节点可关联 HistoricalPlace，也可仅有大致经纬度。
 * segment_unknown = true 表示「与上一节点之间的路段未知」，前端以虚线断开呈现。
 */
class HistoricalRouteStop extends Model
{
    public $timestamps = true;

    protected $table = 'historical_route_stops';

    protected $fillable = [
        'route_id', 'place_id', 'sequence',
        'arrival_year', 'departure_year', 'time_precision',
        'latitude', 'longitude', 'label', 'description',
        'evidence_level', 'source_reference_id',
        'segment_unknown', 'is_pivot', 'status',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'sequence' => 'integer',
        'arrival_year' => 'integer',
        'departure_year' => 'integer',
        'segment_unknown' => 'boolean',
        'is_pivot' => 'boolean',
    ];

    public function route(): BelongsTo
    {
        return $this->belongsTo(HistoricalRoute::class, 'route_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'place_id');
    }

    public function sourceReference(): BelongsTo
    {
        return $this->belongsTo(SourceReference::class, 'source_reference_id');
    }

    /** 有效坐标：优先 place 坐标 */
    public function resolvedLat(): ?float
    {
        return $this->latitude ?? $this->place?->latitude;
    }

    public function resolvedLng(): ?float
    {
        return $this->longitude ?? $this->place?->longitude;
    }

    public function displayName(): string
    {
        return $this->label ?: ($this->place?->name ?? '未知地点');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'place_id' => $this->place_id,
            'name' => $this->displayName(),
            'latitude' => $this->resolvedLat(),
            'longitude' => $this->resolvedLng(),
            'arrival_year' => $this->arrival_year,
            'departure_year' => $this->departure_year,
            'time_precision' => $this->time_precision,
            'description' => $this->description,
            'evidence_level' => $this->evidence_level,
            'segment_unknown' => (bool) $this->segment_unknown,
            'is_pivot' => (bool) $this->is_pivot,
        ];
    }
}
