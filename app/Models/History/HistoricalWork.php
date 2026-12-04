<?php

namespace App\Models\History;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 历史作品模型
 * 书籍、绘画、雕塑、建筑、音乐等
 */
class HistoricalWork extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title', 'title_en', 'work_type',
        'civilization_id', 'period_id',
        'created_year', 'year_precision',
        'creator_display', 'origin_location',
        'description', 'content',
        'license', 'source_url',
        'view_count', 'status',
    ];

    public function civilization(): BelongsTo
    {
        return $this->belongsTo(Civilization::class, 'civilization_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(HistoricalPeriod::class, 'period_id');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(HistoricalPerson::class, 'person_works', 'work_id', 'person_id')
            ->withPivot(['role'])
            ->withTimestamps();
    }

    // ============ 作用域 ============

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    // ============ 访问器 ============

    /** 作品类型中文名 */
    public function getWorkTypeNameAttribute(): string
    {
        return match ($this->work_type) {
            'book' => '书籍',
            'painting' => '绘画',
            'sculpture' => '雕塑',
            'architecture' => '建筑',
            'music' => '音乐',
            'film' => '电影',
            default => $this->work_type ?? '其他',
        };
    }
}
