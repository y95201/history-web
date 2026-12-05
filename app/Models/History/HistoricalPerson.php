<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史人物模型
 */
class HistoricalPerson extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'external_id', 'confidence_level',
        'name', 'other_names', 'name_en', 'original_name', 'alternative_names', 'gender',
        'civilization_id', 'political_entity_id',
        'birth_year', 'death_year',
        'birth_year_precision', 'death_year_precision',
        'birth_place', 'birth_latitude', 'birth_longitude',
        'birth_place_id', 'death_place_id', 'portrait_asset_id',
        'activity_locations', 'occupation', 'category',
        'summary', 'biography',
        'importance', 'view_count', 'sort_order', 'status',
    ];

    protected $casts = [
        'activity_locations' => 'array',
        'alternative_names' => 'array',
    ];

    // ============ 关联关系 ============

    public function birthPlace(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'birth_place_id');
    }

    public function deathPlace(): BelongsTo
    {
        return $this->belongsTo(HistoricalPlace::class, 'death_place_id');
    }

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function politicalEntity(): BelongsTo
    {
        return $this->belongsTo(PoliticalEntity::class, 'political_entity_id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalEvent::class, 'event_people', 'person_id', 'event_id')
            ->withPivot(['role', 'importance'])
            ->withTimestamps();
    }

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalWork::class, 'person_works', 'person_id', 'work_id')
            ->withPivot(['role'])
            ->withTimestamps();
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** 浏览量自增 */
    public function incrementViewCount(): void
    {
        $this->increment('view_count');
    }

    // ============ 访问器 ============

    /** 格式化出生日期 */
    public function getBirthYearDisplayAttribute(): ?string
    {
        return $this->birth_year ? $this->formatYear($this->birth_year) : null;
    }

    public function getLifeSpanAttribute(): ?string
    {
        if (!$this->birth_year && !$this->death_year) return null;
        return ($this->formatYear($this->birth_year ?? 0) ?? '?') . ' - ' . ($this->formatYear($this->death_year ?? 0) ?? '?');
    }

    private function formatYear(int $year): string
    {
        if ($year < 0) return '前' . abs($year);
        if ($year === 0) return '1';
        return (string) $year;
    }
}
