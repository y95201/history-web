<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史事件模型
 * 核心表，记录所有可被探索的历史事件
 */
class HistoricalEvent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id', 'title', 'title_en', 'event_type',
        'period_id', 'political_entity_id',
        'start_year', 'start_month', 'start_day',
        'end_year', 'end_month', 'end_day',
        'year_precision', 'date_controversy', 'confidence_level', 'controversy_note',
        'location_name', 'latitude', 'longitude', 'place_id', 'is_representative_location',
        'summary', 'detail', 'background', 'consequence',
        'importance', 'view_count', 'sort_order', 'status',
    ];

    protected $casts = [
        'is_representative_location' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    // ============ 关联关系 ============

    public function period(): BelongsTo
    {
        return $this->belongsTo(HistoricalPeriod::class, 'period_id');
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class, 'political_entity_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'place_id');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalPerson::class, 'event_people', 'event_id', 'person_id')
            ->withPivot(['role', 'importance'])
            ->withTimestamps();
    }

    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class, 'event_regions', 'event_id', 'region_id')
            ->withTimestamps();
    }

    public function scenes(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalScene::class, 'scene_events', 'event_id', 'scene_id')
            ->withTimestamps();
    }

    // ============ 访问器 ============

    /** 格式化年份显示 */
    public function getYearDisplayAttribute(): string
    {
        $start = $this->formatYear($this->start_year);

        if ($this->end_year && $this->end_year !== $this->start_year) {
            return $start . ' - ' . $this->formatYear($this->end_year);
        }

        return $start;
    }

    private function formatYear(int $year): string
    {
        if ($year < 0) return '公元前' . abs($year) . '年';
        if ($year === 0) return '公元1年';
        return '公元' . $year . '年';
    }

    /** 检查事件是否有坐标 */
    public function hasCoordinates(): bool
    {
        return !is_null($this->latitude) && !is_null($this->longitude);
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** 按年份范围筛选 */
    public function scopeInYear($query, int $year)
    {
        return $query->where('start_year', '<=', $year)
            ->where(function ($q) use ($year) {
                $q->whereNull('end_year')
                    ->orWhere('end_year', '>=', $year);
            });
    }

    public function scopeInYearRange($query, int $start, int $end)
    {
        return $query->where('start_year', '>=', $start)
            ->where('start_year', '<=', $end);
    }

    // ============ 辅助方法 ============

    /** 增加浏览量 */
    public function incrementViewCount(): void
    {
        $this->increment('view_count');
    }
}
