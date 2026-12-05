<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史地点模型
 * 如：城市、建筑、遗址、山脉等
 */
class HistoricalPlace extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id', 'confidence_level',
        'name', 'name_en', 'original_name', 'alternative_names', 'place_type',
        'region_id', 'political_entity_id', 'civilization_id',
        'latitude', 'longitude', 'elevation',
        'founded_year', 'destroyed_year', 'start_year', 'end_year', 'time_precision',
        'modern_location', 'historical_region',
        'description', 'historical_significance',
        'source_reference_id',
        'view_count', 'status',
    ];

    protected $casts = [
        'alternative_names' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public const PLACE_TYPE_NAMES = [
        'ancient_city' => '古代城市',
        'capital' => '都城',
        'battlefield' => '战场',
        'monument' => '历史建筑/纪念物',
        'archaeological_site' => '考古遗址',
        'birthplace' => '出生地',
        'religious_site' => '宗教场所',
        'trade_center' => '贸易中心',
        'other' => '其他',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class, 'political_entity_id');
    }

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function sourceReference(): BelongsTo
    {
        return $this->belongsTo(SourceReference::class, 'source_reference_id');
    }

    public function hasCoordinates(): bool
    {
        return !is_null($this->latitude) && !is_null($this->longitude);
    }

    public function getPlaceTypeNameAttribute(): string
    {
        return self::PLACE_TYPE_NAMES[$this->place_type] ?? ($this->place_type ?: '其他');
    }
}
