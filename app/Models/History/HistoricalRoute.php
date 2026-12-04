<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史路线（人物旅行 / 人口迁徙 / 军事远征 / 贸易 / 海上航线 / 文化传播 …）
 */
class HistoricalRoute extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'original_name', 'alternative_names', 'route_type',
        'description', 'historical_background',
        'start_year', 'end_year', 'time_precision',
        'start_place_id', 'end_place_id', 'civilization_id', 'political_entity_id',
        'route_geometry', 'evidence_level', 'confidence_level',
        'source_reference_id', 'uncertainty_note',
        'display_color', 'display_width', 'line_style',
        'sort_order', 'status',
    ];

    protected $casts = [
        'alternative_names' => 'array',
        'start_year' => 'integer',
        'end_year' => 'integer',
        'display_width' => 'float',
        'status' => 'integer',
    ];

    public const ROUTE_TYPES = [
        'travel' => '人物旅行路线',
        'migration' => '人口迁徙路线',
        'military' => '军事远征路线',
        'trade' => '贸易路线',
        'maritime' => '海上航线',
        'cultural' => '文化传播路线',
        'diplomatic' => '外交使团路线',
        'exploration' => '探险路线',
        'other' => '其他',
    ];

    public const EVIDENCE_LEVELS = [
        'documented' => '有明确史料记录',
        'reconstructed' => '据多方史料重建',
        'approximate' => '大致路线',
        'illustrative' => '示意路线',
    ];

    public const CONFIDENCE_LEVELS = [
        'high' => '高',
        'medium' => '中',
        'low' => '低',
        'unknown' => '未知',
    ];

    /** 路线类型默认颜色（后台未配置时使用） */
    public const DEFAULT_COLORS = [
        'travel' => '#d4a853',
        'migration' => '#4fc3c7',
        'military' => '#c85a54',
        'trade' => '#e08a3c',
        'maritime' => '#3a86c8',
        'cultural' => '#9b7bd4',
        'diplomatic' => '#6ba86e',
        'exploration' => '#a87842',
        'other' => '#8b93a5',
    ];

    public function stops(): HasMany
    {
        return $this->hasMany(HistoricalRouteStop::class, 'route_id')->orderBy('sequence');
    }

    public function startPlace(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'start_place_id');
    }

    public function endPlace(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'end_place_id');
    }

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class, 'political_entity_id');
    }

    public function sourceReference(): BelongsTo
    {
        return $this->belongsTo(SourceReference::class, 'source_reference_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** 指定年份有效：与年份区间有交集；时间缺失视为长期有效 */
    public function scopeEffectiveAt($query, int $year)
    {
        return $query->where(function ($q) use ($year) {
            $q->whereNull('start_year')->whereNull('end_year')
                ->orWhere(function ($q2) use ($year) {
                    $q2->where('start_year', '<=', $year)
                        ->where(function ($q3) use ($year) {
                            $q3->whereNull('end_year')->orWhere('end_year', '>=', $year);
                        });
                });
        });
    }

    public function color(): string
    {
        return $this->display_color ?: (self::DEFAULT_COLORS[$this->route_type] ?? '#8b93a5');
    }

    public function toApiArray(bool $withStops = false): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'original_name' => $this->original_name,
            'alternative_names' => $this->alternative_names,
            'route_type' => $this->route_type,
            'route_type_label' => self::ROUTE_TYPES[$this->route_type] ?? $this->route_type,
            'description' => $this->description,
            'historical_background' => $this->historical_background,
            'start_year' => $this->start_year,
            'end_year' => $this->end_year,
            'time_precision' => $this->time_precision,
            'evidence_level' => $this->evidence_level,
            'evidence_label' => self::EVIDENCE_LEVELS[$this->evidence_level] ?? $this->evidence_level,
            'confidence_level' => $this->confidence_level,
            'confidence_label' => self::CONFIDENCE_LEVELS[$this->confidence_level] ?? $this->confidence_level,
            'uncertainty_note' => $this->uncertainty_note,
            'display_color' => $this->color(),
            'display_width' => $this->display_width,
            'line_style' => $this->line_style,
            'start_place' => $this->startPlace?->only(['id', 'name', 'latitude', 'longitude']),
            'end_place' => $this->endPlace?->only(['id', 'name', 'latitude', 'longitude']),
            'civilization' => $this->civilization?->only(['id', 'name']),
            'political_entity' => $this->politicalEntity?->only(['id', 'name']),
            'source_reference' => $this->sourceReference?->only(['id', 'title', 'author', 'publish_year']),
        ];

        if ($withStops) {
            $data['stops'] = $this->stops
                ->filter(fn ($s) => $s->status == 1 && $s->latitude !== null && $s->longitude !== null)
                ->map(fn (HistoricalRouteStop $s) => $s->toApiArray())
                ->values();
        }

        return $data;
    }
}
