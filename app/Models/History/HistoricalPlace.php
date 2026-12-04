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
        'name', 'name_en', 'place_type',
        'region_id', 'political_entity_id',
        'latitude', 'longitude', 'elevation',
        'founded_year', 'destroyed_year',
        'description', 'historical_significance',
        'view_count', 'status',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class, 'political_entity_id');
    }

    public function hasCoordinates(): bool
    {
        return !is_null($this->latitude) && !is_null($this->longitude);
    }
}
