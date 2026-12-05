<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 政权模型
 * 如：罗马帝国、汉朝、阿拔斯王朝、明朝等
 */
class PoliticalEntity extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id',
        'name',
        'name_en',
        'type',
        'capital',
        'predecessor_id',
        'successor_id',
        'confidence_level',
        'civilization_id',
        'region_id',
        'start_year',
        'end_year',
        'description',
        'sort_order',
        'status',
    ];

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(HistoricalEvent::class, 'political_entity_id');
    }

    public function people(): HasMany
    {
        return $this->hasMany(HistoricalPerson::class, 'political_entity_id');
    }

    public function places(): HasMany
    {
        return $this->hasMany(HistoricalPlace::class, 'political_entity_id');
    }
}
