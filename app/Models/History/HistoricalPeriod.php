<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史时期模型
 * 如：古典时代、中世纪、文艺复兴、启蒙时代等
 */
class HistoricalPeriod extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id',
        'name',
        'name_en',
        'start_year',
        'end_year',
        'description',
        'sort_order',
        'status',
    ];

    // ============ 关联关系 ============

    public function events(): HasMany
    {
        return $this->hasMany(HistoricalEvent::class, 'period_id');
    }

    public function works(): HasMany
    {
        return $this->hasMany(HistoricalWork::class, 'period_id');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(HistoricalScene::class, 'period_id');
    }

    // ============ 访问器 ============

    /** 格式化显示年份范围 */
    public function getYearRangeAttribute(): string
    {
        return $this->formatYear($this->start_year) . ' - ' . $this->formatYear($this->end_year);
    }

    private function formatYear(int $year): string
    {
        if ($year < 0) return '前' . abs($year) . '年';
        if ($year === 0) return '公元1年';
        return '公元' . $year . '年';
    }

    /** 检查某年份是否在该时期内 */
    public function containsYear(int $year): bool
    {
        return $year >= $this->start_year && $year <= $this->end_year;
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
