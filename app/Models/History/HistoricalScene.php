<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史场景模型
 * 3D 历史场景：古代城市、建筑、战场、生活场景等
 */
class HistoricalScene extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'name_en', 'scene_type',
        'period_id', 'place_id',
        'year', 'description', 'script',
        'model_file', 'texture_url',
        'camera_settings', 'lighting_settings',
        'quality', 'is_code_generated', 'code_path',
        'view_count', 'status',
    ];

    protected $casts = [
        'camera_settings' => 'array',
        'lighting_settings' => 'array',
        'is_code_generated' => 'boolean',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(HistoricalPeriod::class, 'period_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'place_id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalEvent::class, 'scene_events', 'scene_id', 'event_id')
            ->withTimestamps();
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
