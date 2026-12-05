<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 地区模型
 * 如：地中海地区、东亚、西亚、欧洲等
 */
class Region extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id',
        'name',
        'name_en',
        'parent_id',
        'description',
        'latitude',
        'longitude',
        'sort_order',
        'status',
    ];

    // ============ 关联关系 ============

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function politicalEntities(): HasMany
    {
        return $this->hasMany(PoliticalEntity::class, 'region_id');
    }

    public function places(): HasMany
    {
        return $this->hasMany(HistoricalPlace::class, 'region_id');
    }

    public function events()
    {
        return $this->belongsToMany(HistoricalEvent::class, 'event_regions', 'region_id', 'event_id');
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
